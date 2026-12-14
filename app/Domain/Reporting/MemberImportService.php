<?php

namespace App\Domain\Reporting;

use App\Domain\Audit\ActivityLogger;
use App\Domain\Membership\Enums\MembershipSource;
use App\Domain\Membership\MembershipService;
use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MemberImportService
{
    public const MAX_ROWS = 1000;

    public function __construct(
        private MembershipService $memberships,
        private ActivityLogger $logger,
    ) {}

    /**
     * Dry-run preview of a CSV import without persisting any memberships.
     *
     * @return array{
     *     total_rows: int,
     *     valid_count: int,
     *     duplicate_count: int,
     *     error_count: int,
     *     rows: list<array{row_number: int, identifier: string, status: string, message: string, user_id: ?int}>
     * }
     */
    public function preview(Business $business, User $actor, string $csvContent): array
    {
        if (! $business->isActive()) {
            throw ValidationException::withMessages([
                'business' => 'Import member hanya tersedia untuk usaha aktif.',
            ]);
        }

        Gate::forUser($actor)->authorize('manageMemberships', $business);

        $parsedRows = $this->parseCsv($csvContent);

        if ($parsedRows === []) {
            throw ValidationException::withMessages([
                'file' => 'File CSV kosong atau tidak memiliki baris data.',
            ]);
        }

        if (count($parsedRows) > self::MAX_ROWS) {
            throw ValidationException::withMessages([
                'file' => 'Maksimal '.self::MAX_ROWS.' baris data per import.',
            ]);
        }

        $emails = [];
        $phones = [];
        foreach ($parsedRows as $parsed) {
            if ($parsed['email'] !== '') {
                $emails[] = $parsed['email'];
            }
            if ($parsed['phone'] !== '') {
                $phones[] = $parsed['phone'];
            }
        }

        $usersByEmail = $emails !== []
            ? User::query()->whereIn('email', array_unique($emails))->get()->keyBy(fn (User $u) => Str::lower($u->email))
            : collect();

        $usersByPhone = $phones !== []
            ? User::query()->whereIn('phone', array_unique($phones))->get()->keyBy('phone')
            : collect();

        $candidateUserIds = $usersByEmail->pluck('id')->merge($usersByPhone->pluck('id'))->unique()->values()->all();

        $existingMemberUserIds = $candidateUserIds !== []
            ? Membership::query()
                ->where('business_id', $business->getKey())
                ->whereIn('customer_id', $candidateUserIds)
                ->pluck('customer_id')
                ->flip()
                ->all()
            : [];

        $seenUserIds = [];
        $seenIdentifiers = [];
        $rows = [];
        $validCount = 0;
        $duplicateCount = 0;
        $errorCount = 0;

        foreach ($parsedRows as $parsed) {
            $rowNumber = $parsed['row_number'];
            $email = $parsed['email'];
            $phone = $parsed['phone'];
            $identifier = $email !== '' ? $email : $phone;

            if ($identifier === '') {
                $errorCount++;
                $rows[] = [
                    'row_number' => $rowNumber,
                    'identifier' => '—',
                    'status' => 'error',
                    'message' => 'Email atau nomor HP wajib diisi.',
                    'user_id' => null,
                ];

                continue;
            }

            if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errorCount++;
                $rows[] = [
                    'row_number' => $rowNumber,
                    'identifier' => $identifier,
                    'status' => 'error',
                    'message' => 'Format email tidak valid.',
                    'user_id' => null,
                ];

                continue;
            }

            if (isset($seenIdentifiers[$identifier])) {
                $duplicateCount++;
                $rows[] = [
                    'row_number' => $rowNumber,
                    'identifier' => $identifier,
                    'status' => 'duplicate',
                    'message' => 'Duplikat di dalam file CSV.',
                    'user_id' => null,
                ];

                continue;
            }
            $seenIdentifiers[$identifier] = true;

            /** @var ?User $user */
            $user = $email !== ''
                ? $usersByEmail->get($email)
                : $usersByPhone->get($phone);

            if ($user === null && $email !== '' && $phone !== '') {
                $user = $usersByPhone->get($phone);
            }

            if ($user === null) {
                $errorCount++;
                $rows[] = [
                    'row_number' => $rowNumber,
                    'identifier' => $identifier,
                    'status' => 'error',
                    'message' => 'Akun customer belum terdaftar.',
                    'user_id' => null,
                ];

                continue;
            }

            if ($user->isBlocked()) {
                $errorCount++;
                $rows[] = [
                    'row_number' => $rowNumber,
                    'identifier' => $identifier,
                    'status' => 'error',
                    'message' => 'Akun customer diblokir.',
                    'user_id' => $user->getKey(),
                ];

                continue;
            }

            if (isset($existingMemberUserIds[$user->getKey()])) {
                $duplicateCount++;
                $rows[] = [
                    'row_number' => $rowNumber,
                    'identifier' => $identifier,
                    'status' => 'duplicate',
                    'message' => 'Sudah menjadi member usaha ini.',
                    'user_id' => $user->getKey(),
                ];

                continue;
            }

            if (isset($seenUserIds[$user->getKey()])) {
                $duplicateCount++;
                $rows[] = [
                    'row_number' => $rowNumber,
                    'identifier' => $identifier,
                    'status' => 'duplicate',
                    'message' => 'Akun duplikat di dalam file CSV.',
                    'user_id' => $user->getKey(),
                ];

                continue;
            }

            $seenUserIds[$user->getKey()] = true;
            $validCount++;
            $rows[] = [
                'row_number' => $rowNumber,
                'identifier' => $identifier,
                'status' => 'valid',
                'message' => 'Siap diimport.',
                'user_id' => $user->getKey(),
            ];
        }

        return [
            'total_rows' => count($rows),
            'valid_count' => $validCount,
            'duplicate_count' => $duplicateCount,
            'error_count' => $errorCount,
            'rows' => $rows,
        ];
    }

    /**
     * Execute an idempotent member import for valid rows.
     *
     * @return array{
     *     total_rows: int,
     *     imported_count: int,
     *     duplicate_count: int,
     *     error_count: int,
     *     error_rows: list<array{row_number: int, identifier: string, status: string, message: string}>
     * }
     */
    public function execute(Business $business, User $actor, string $csvContent): array
    {
        $preview = $this->preview($business, $actor, $csvContent);

        $importedCount = 0;
        $duplicateCount = 0;
        $errorCount = 0;
        $errorRows = [];

        $validUserIds = array_values(array_filter(array_map(
            static fn (array $r) => $r['status'] === 'valid' ? $r['user_id'] : null,
            $preview['rows'],
        )));

        $users = $validUserIds !== []
            ? User::query()->whereIn('id', $validUserIds)->get()->keyBy('id')
            : collect();

        foreach ($preview['rows'] as $row) {
            if ($row['status'] === 'duplicate') {
                $duplicateCount++;
                $errorRows[] = [
                    'row_number' => $row['row_number'],
                    'identifier' => $row['identifier'],
                    'status' => 'duplicate',
                    'message' => $row['message'],
                ];

                continue;
            }

            if ($row['status'] !== 'valid' || $row['user_id'] === null) {
                $errorCount++;
                $errorRows[] = [
                    'row_number' => $row['row_number'],
                    'identifier' => $row['identifier'],
                    'status' => 'error',
                    'message' => $row['message'],
                ];

                continue;
            }

            /** @var ?User $user */
            $user = $users->get($row['user_id']);
            if ($user === null) {
                $errorCount++;
                $errorRows[] = [
                    'row_number' => $row['row_number'],
                    'identifier' => $row['identifier'],
                    'status' => 'error',
                    'message' => 'Akun tidak ditemukan.',
                ];

                continue;
            }

            $this->memberships->join($business, $user, MembershipSource::Import, $actor);
            $importedCount++;
        }

        $this->logger->log('membership.imported', $actor, $business, $business, [
            'total_rows' => $preview['total_rows'],
            'imported_count' => $importedCount,
            'duplicate_count' => $duplicateCount,
            'error_count' => $errorCount,
        ]);

        return [
            'total_rows' => $preview['total_rows'],
            'imported_count' => $importedCount,
            'duplicate_count' => $duplicateCount,
            'error_count' => $errorCount,
            'error_rows' => $errorRows,
        ];
    }

    /**
     * @return list<array{row_number: int, email: string, phone: string}>
     */
    private function parseCsv(string $csvContent): array
    {
        $clean = preg_replace('/^\xEF\xBB\xBF/', '', $csvContent) ?? $csvContent;
        $lines = preg_split("/\r\n|\n|\r/", trim($clean));

        if ($lines === false || $lines === [] || (count($lines) === 1 && trim($lines[0]) === '')) {
            return [];
        }

        $header = str_getcsv((string) array_shift($lines));
        $normalizedHeader = array_map(static fn (?string $col) => Str::lower(trim((string) $col)), $header);

        $emailIdx = array_search('email', $normalizedHeader, true);
        $phoneIdx = array_search('phone', $normalizedHeader, true);
        $identifierIdx = array_search('identifier', $normalizedHeader, true);

        if ($emailIdx === false && $phoneIdx === false && $identifierIdx === false) {
            throw ValidationException::withMessages([
                'file' => 'Header CSV wajib memiliki kolom email, phone, atau identifier.',
            ]);
        }

        $rows = [];
        $rowNumber = 1;

        foreach ($lines as $line) {
            $rowNumber++;
            if (trim($line) === '') {
                continue;
            }

            $cols = str_getcsv($line);
            $email = $emailIdx !== false ? Str::lower(trim((string) ($cols[$emailIdx] ?? ''))) : '';
            $phone = $phoneIdx !== false ? trim((string) ($cols[$phoneIdx] ?? '')) : '';

            if ($email === '' && $phone === '' && $identifierIdx !== false) {
                $rawIdentifier = trim((string) ($cols[$identifierIdx] ?? ''));
                if (str_contains($rawIdentifier, '@')) {
                    $email = Str::lower($rawIdentifier);
                } else {
                    $phone = $rawIdentifier;
                }
            }

            $rows[] = [
                'row_number' => $rowNumber,
                'email' => $email,
                'phone' => $phone,
            ];
        }

        return $rows;
    }
}
