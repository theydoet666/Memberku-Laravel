<?php

namespace App\Domain\Reporting;

use App\Domain\Audit\ActivityLogger;
use App\Domain\Reporting\Enums\ReportExportStatus;
use App\Domain\Reporting\Enums\ReportExportType;
use App\Domain\Reporting\Jobs\GenerateReportExportJob;
use App\Models\Business;
use App\Models\Membership;
use App\Models\ReportExport;
use App\Models\RewardRedemption;
use App\Models\StampLedger;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ReportExportService
{
    public function __construct(private ActivityLogger $logger) {}

    public function requestExport(
        Business $business,
        User $actor,
        ReportExportType $type,
        ReportFilters $filters,
    ): ReportExport {
        if (! $business->isActive()) {
            throw ValidationException::withMessages([
                'business' => 'Export hanya tersedia untuk usaha aktif.',
            ]);
        }

        Gate::forUser($actor)->authorize('exportReports', $business);

        $export = ReportExport::create([
            'business_id' => $business->getKey(),
            'requested_by' => $actor->getKey(),
            'report_type' => $type->value,
            'filters' => $filters->toArray(),
            'status' => ReportExportStatus::Pending->value,
            'file_name' => sprintf('%s-%s-%s.csv', $business->slug, $type->value, now()->format('Ymd-His')),
        ]);

        $this->logger->log('report.export_requested', $actor, $business, $export, [
            'report_type' => $type->value,
        ]);

        GenerateReportExportJob::dispatch($export->getKey());

        return $export->refresh();
    }

    public function process(ReportExport $export): ReportExport
    {
        $business = $export->business;

        if ($business === null || ! $business->isActive()) {
            $export->forceFill([
                'status' => ReportExportStatus::Failed->value,
                'error_message' => 'Usaha tidak aktif atau tidak ditemukan.',
            ])->save();

            return $export;
        }

        $export->forceFill([
            'status' => ReportExportStatus::Processing->value,
            'error_message' => null,
        ])->save();

        try {
            $filters = ReportFilters::fromArray($export->filters ?? []);
            $path = sprintf('exports/%d/%s.csv', $business->getKey(), Str::uuid()->toString());

            $disk = Storage::disk('local');
            $handle = fopen('php://temp', 'r+b');
            if ($handle === false) {
                throw new \RuntimeException('Gagal membuka stream export.');
            }

            // UTF-8 BOM so Excel opens Indonesian characters cleanly.
            fwrite($handle, "\xEF\xBB\xBF");

            $rowCount = match ($export->report_type) {
                ReportExportType::Members => $this->writeMembers($handle, $business, $filters),
                ReportExportType::Transactions => $this->writeTransactions($handle, $business, $filters),
                ReportExportType::Redemptions => $this->writeRedemptions($handle, $business, $filters),
                ReportExportType::StampLedgers => $this->writeStampLedgers($handle, $business, $filters),
            };

            rewind($handle);
            $disk->put($path, $handle);
            fclose($handle);

            $export->forceFill([
                'status' => ReportExportStatus::Completed->value,
                'file_path' => $path,
                'row_count' => $rowCount,
                'completed_at' => now(),
                'expires_at' => now()->addDay(),
            ])->save();

            $this->logger->log('report.export_completed', $export->requester, $business, $export, [
                'report_type' => $export->report_type->value,
                'row_count' => $rowCount,
            ]);
        } catch (Throwable $e) {
            $export->forceFill([
                'status' => ReportExportStatus::Failed->value,
                'error_message' => Str::limit($e->getMessage(), 500),
            ])->save();
        }

        return $export->refresh();
    }

    /**
     * @param  resource  $handle
     */
    private function writeMembers($handle, Business $business, ReportFilters $filters): int
    {
        $this->putCsvRow($handle, [
            'member_number',
            'name',
            'email_masked',
            'phone_masked',
            'status',
            'source',
            'joined_at',
            'total_stamps',
        ]);

        [$fromUtc, $toUtc] = $filters->utcRange($business);
        $tz = $business->timezone ?: 'Asia/Jakarta';
        $count = 0;

        Membership::query()
            ->with(['customer:id,name,email,phone', 'loyaltyWallets' => fn ($q) => $q->where('business_id', $business->getKey())])
            ->where('business_id', $business->getKey())
            ->when($fromUtc !== null, fn (Builder $q) => $q->where('joined_at', '>=', $fromUtc))
            ->when($toUtc !== null, fn (Builder $q) => $q->where('joined_at', '<=', $toUtc))
            ->when($filters->status !== null, fn (Builder $q) => $q->where('status', $filters->status))
            ->orderBy('id')
            ->chunkById(500, function ($memberships) use ($handle, $tz, &$count): void {
                foreach ($memberships as $membership) {
                    $totalStamps = (int) $membership->loyaltyWallets->sum('balance_stamps');
                    $this->putCsvRow($handle, [
                        $membership->member_number,
                        $membership->customer?->name ?? '-',
                        self::maskEmail($membership->customer?->email),
                        self::maskPhone($membership->customer?->phone),
                        $membership->status->value,
                        $membership->source->value,
                        $membership->joined_at?->copy()->setTimezone($tz)->format('Y-m-d H:i:s') ?? '',
                        (string) $totalStamps,
                    ]);
                    $count++;
                }
            });

        return $count;
    }

    /**
     * @param  resource  $handle
     */
    private function writeTransactions($handle, Business $business, ReportFilters $filters): int
    {
        $this->putCsvRow($handle, [
            'transaction_number',
            'member_number',
            'status',
            'subtotal',
            'discount_amount',
            'tax_amount',
            'total_amount',
            'refunded_amount',
            'currency',
            'staff_name',
            'occurred_at',
        ]);

        [$fromUtc, $toUtc] = $filters->utcRange($business);
        $tz = $business->timezone ?: 'Asia/Jakarta';
        $count = 0;

        Transaction::query()
            ->with(['membership:id,member_number', 'recorder:id,name'])
            ->where('business_id', $business->getKey())
            ->when($fromUtc !== null, fn (Builder $q) => $q->where('occurred_at', '>=', $fromUtc))
            ->when($toUtc !== null, fn (Builder $q) => $q->where('occurred_at', '<=', $toUtc))
            ->when($filters->status !== null, fn (Builder $q) => $q->where('status', $filters->status))
            ->when($filters->staffUserId !== null, fn (Builder $q) => $q->where('recorded_by', $filters->staffUserId))
            ->orderBy('id')
            ->chunkById(500, function ($transactions) use ($handle, $tz, &$count): void {
                foreach ($transactions as $tx) {
                    $this->putCsvRow($handle, [
                        $tx->transaction_number,
                        $tx->membership?->member_number ?? '-',
                        $tx->status->value,
                        (string) $tx->subtotal,
                        (string) $tx->discount_amount,
                        (string) $tx->tax_amount,
                        (string) $tx->total_amount,
                        (string) $tx->refunded_amount,
                        $tx->currency,
                        $tx->recorder?->name ?? '-',
                        $tx->occurred_at?->copy()->setTimezone($tz)->format('Y-m-d H:i:s') ?? '',
                    ]);
                    $count++;
                }
            });

        return $count;
    }

    /**
     * @param  resource  $handle
     */
    private function writeRedemptions($handle, Business $business, ReportFilters $filters): int
    {
        $this->putCsvRow($handle, [
            'redemption_number',
            'member_number',
            'reward_name',
            'program_name',
            'status',
            'mode_applied',
            'stamps_charged',
            'stamps_restored',
            'requested_at',
            'confirmed_at',
            'fulfilled_at',
        ]);

        [$fromUtc, $toUtc] = $filters->utcRange($business);
        $tz = $business->timezone ?: 'Asia/Jakarta';
        $count = 0;

        RewardRedemption::query()
            ->with(['membership:id,member_number', 'reward:id,name', 'program:id,name'])
            ->where('business_id', $business->getKey())
            ->when($fromUtc !== null, fn (Builder $q) => $q->where('requested_at', '>=', $fromUtc))
            ->when($toUtc !== null, fn (Builder $q) => $q->where('requested_at', '<=', $toUtc))
            ->when($filters->programId !== null, fn (Builder $q) => $q->where('loyalty_program_id', $filters->programId))
            ->when($filters->rewardId !== null, fn (Builder $q) => $q->where('loyalty_reward_id', $filters->rewardId))
            ->when($filters->status !== null, fn (Builder $q) => $q->where('status', $filters->status))
            ->when($filters->staffUserId !== null, fn (Builder $q) => $q->where('confirmed_by_user_id', $filters->staffUserId))
            ->orderBy('id')
            ->chunkById(500, function ($redemptions) use ($handle, $tz, &$count): void {
                foreach ($redemptions as $redemption) {
                    $this->putCsvRow($handle, [
                        $redemption->redemption_number,
                        $redemption->membership?->member_number ?? '-',
                        $redemption->reward?->name ?? '-',
                        $redemption->program?->name ?? '-',
                        $redemption->status->value,
                        $redemption->mode_applied?->value ?? '-',
                        (string) $redemption->stamps_charged,
                        (string) $redemption->stamps_restored,
                        $redemption->requested_at?->copy()->setTimezone($tz)->format('Y-m-d H:i:s') ?? '',
                        $redemption->confirmed_at?->copy()->setTimezone($tz)->format('Y-m-d H:i:s') ?? '',
                        $redemption->fulfilled_at?->copy()->setTimezone($tz)->format('Y-m-d H:i:s') ?? '',
                    ]);
                    $count++;
                }
            });

        return $count;
    }

    /**
     * @param  resource  $handle
     */
    private function writeStampLedgers($handle, Business $business, ReportFilters $filters): int
    {
        $this->putCsvRow($handle, [
            'ledger_id',
            'member_number',
            'program_name',
            'entry_type',
            'stamps_delta',
            'balance_after',
            'reason',
            'posted_at',
        ]);

        [$fromUtc, $toUtc] = $filters->utcRange($business);
        $tz = $business->timezone ?: 'Asia/Jakarta';
        $count = 0;

        StampLedger::query()
            ->with(['membership:id,member_number', 'program:id,name'])
            ->where('business_id', $business->getKey())
            ->when($fromUtc !== null, fn (Builder $q) => $q->where('posted_at', '>=', $fromUtc))
            ->when($toUtc !== null, fn (Builder $q) => $q->where('posted_at', '<=', $toUtc))
            ->when($filters->programId !== null, fn (Builder $q) => $q->where('loyalty_program_id', $filters->programId))
            ->when($filters->staffUserId !== null, fn (Builder $q) => $q->where('actor_user_id', $filters->staffUserId))
            ->orderBy('id')
            ->chunkById(500, function ($ledgers) use ($handle, $tz, &$count): void {
                foreach ($ledgers as $ledger) {
                    $this->putCsvRow($handle, [
                        (string) $ledger->getKey(),
                        $ledger->membership?->member_number ?? '-',
                        $ledger->program?->name ?? '-',
                        $ledger->entry_type->value,
                        (string) $ledger->stamps_delta,
                        (string) $ledger->balance_after,
                        $ledger->reason ?? '',
                        $ledger->posted_at?->copy()->setTimezone($tz)->format('Y-m-d H:i:s') ?? '',
                    ]);
                    $count++;
                }
            });

        return $count;
    }

    /**
     * Prevent CSV formula injection (=, +, -, @, tab, CR) when opened in spreadsheets.
     *
     * @param  resource  $handle
     * @param  list<string>  $fields
     */
    private function putCsvRow($handle, array $fields): void
    {
        $sanitized = array_map(static function (string $value): string {
            if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                return "'".$value;
            }

            return $value;
        }, $fields);

        fputcsv($handle, $sanitized);
    }

    public static function maskEmail(?string $email): string
    {
        if ($email === null || $email === '' || ! str_contains($email, '@')) {
            return '';
        }

        [$local, $domain] = explode('@', $email, 2);
        $prefix = mb_substr($local, 0, min(2, mb_strlen($local)));

        return $prefix.'***@'.$domain;
    }

    public static function maskPhone(?string $phone): string
    {
        if ($phone === null || $phone === '') {
            return '';
        }

        $len = mb_strlen($phone);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }

        return mb_substr($phone, 0, 3).str_repeat('*', max(2, $len - 6)).mb_substr($phone, -3);
    }
}
