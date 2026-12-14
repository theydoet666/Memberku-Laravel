<?php

namespace App\Domain\Reporting;

use App\Domain\Loyalty\Enums\LedgerEntryType;
use App\Domain\Membership\Enums\MembershipStatus;
use App\Domain\Rewards\Enums\RedemptionStatus;
use App\Domain\Transactions\Enums\TransactionStatus;
use App\Models\Business;
use App\Models\LoyaltyReward;
use App\Models\Membership;
use App\Models\RewardRedemption;
use App\Models\StampLedger;
use App\Models\Transaction;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ReportingService
{
    /**
     * Compute consistent owner/manager analytics metrics for the given business.
     *
     * @return array{
     *     active_members: int,
     *     new_members: int,
     *     transactions_completed: int,
     *     transactions_voided_or_refunded: int,
     *     transactions_revenue: string,
     *     stamps_earned: int,
     *     stamps_redeemed: int,
     *     stamps_expired: int,
     *     stamps_adjusted: int,
     *     stamps_reversed: int,
     *     redemptions_total: int,
     *     redemptions_confirmed: int,
     *     redemptions_fulfilled: int,
     *     redemptions_cancelled: int
     * }
     */
    public function summary(Business $business, ReportFilters $filters): array
    {
        [$fromUtc, $toUtc] = $filters->utcRange($business);
        $businessId = $business->getKey();

        $activeMembers = Membership::query()
            ->where('business_id', $businessId)
            ->where('status', MembershipStatus::Active->value)
            ->count();

        $newMembers = Membership::query()
            ->where('business_id', $businessId)
            ->when($fromUtc !== null, fn (Builder $q) => $q->where('joined_at', '>=', $fromUtc))
            ->when($toUtc !== null, fn (Builder $q) => $q->where('joined_at', '<=', $toUtc))
            ->count();

        $txBase = Transaction::query()
            ->where('business_id', $businessId)
            ->when($fromUtc !== null, fn (Builder $q) => $q->where('occurred_at', '>=', $fromUtc))
            ->when($toUtc !== null, fn (Builder $q) => $q->where('occurred_at', '<=', $toUtc))
            ->when($filters->staffUserId !== null, fn (Builder $q) => $q->where('recorded_by', $filters->staffUserId))
            ->when($filters->status !== null, fn (Builder $q) => $q->where('status', $filters->status));

        $completedTxQuery = (clone $txBase)->where('status', TransactionStatus::Completed->value);
        $transactionsCompleted = $completedTxQuery->count();
        $transactionsRevenue = (string) number_format((float) ((clone $completedTxQuery)->sum('total_amount') ?? 0), 2, '.', '');

        $transactionsVoidedOrRefunded = (clone $txBase)
            ->whereIn('status', [
                TransactionStatus::Voided->value,
                TransactionStatus::Refunded->value,
                TransactionStatus::PartiallyRefunded->value,
            ])
            ->count();

        $ledgerTotals = StampLedger::query()
            ->selectRaw('entry_type, COALESCE(SUM(stamps_delta), 0) as total_delta')
            ->where('business_id', $businessId)
            ->when($fromUtc !== null, fn (Builder $q) => $q->where('posted_at', '>=', $fromUtc))
            ->when($toUtc !== null, fn (Builder $q) => $q->where('posted_at', '<=', $toUtc))
            ->when($filters->programId !== null, fn (Builder $q) => $q->where('loyalty_program_id', $filters->programId))
            ->when($filters->staffUserId !== null, fn (Builder $q) => $q->where('actor_user_id', $filters->staffUserId))
            ->groupBy('entry_type')
            ->pluck('total_delta', 'entry_type');

        $stampsEarned = (int) ($ledgerTotals[LedgerEntryType::Earn->value] ?? 0);
        $stampsRedeemed = abs((int) ($ledgerTotals[LedgerEntryType::Redeem->value] ?? 0))
            + abs((int) ($ledgerTotals[LedgerEntryType::Reset->value] ?? 0));
        $stampsExpired = abs((int) ($ledgerTotals[LedgerEntryType::Expire->value] ?? 0));
        $stampsAdjusted = (int) ($ledgerTotals[LedgerEntryType::Adjustment->value] ?? 0);
        $stampsReversed = (int) ($ledgerTotals[LedgerEntryType::Reversal->value] ?? 0);

        $redemptionCounts = $this->redemptionBaseQuery($business, $filters, $fromUtc, $toUtc)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $confirmed = (int) ($redemptionCounts[RedemptionStatus::Confirmed->value] ?? 0);
        $fulfilled = (int) ($redemptionCounts[RedemptionStatus::Fulfilled->value] ?? 0);
        $cancelled = (int) ($redemptionCounts[RedemptionStatus::Cancelled->value] ?? 0);
        $pending = (int) ($redemptionCounts[RedemptionStatus::Pending->value] ?? 0);
        $expired = (int) ($redemptionCounts[RedemptionStatus::Expired->value] ?? 0);

        return [
            'active_members' => $activeMembers,
            'new_members' => $newMembers,
            'transactions_completed' => $transactionsCompleted,
            'transactions_voided_or_refunded' => $transactionsVoidedOrRefunded,
            'transactions_revenue' => $transactionsRevenue,
            'stamps_earned' => $stampsEarned,
            'stamps_redeemed' => $stampsRedeemed,
            'stamps_expired' => $stampsExpired,
            'stamps_adjusted' => $stampsAdjusted,
            'stamps_reversed' => $stampsReversed,
            'redemptions_total' => $confirmed + $fulfilled + $cancelled + $pending + $expired,
            'redemptions_confirmed' => $confirmed,
            'redemptions_fulfilled' => $fulfilled,
            'redemptions_cancelled' => $cancelled,
        ];
    }

    /**
     * @return Collection<int, array{
     *     reward_id: int,
     *     reward_name: string,
     *     program_name: string,
     *     status: string,
     *     stamp_cost: int,
     *     stock_quantity: ?int,
     *     redeemed_quantity: int,
     *     remaining_stock: ?int,
     *     period_confirmed: int,
     *     period_fulfilled: int,
     *     period_cancelled: int,
     *     period_stamps_charged: int
     * }>
     */
    public function rewardAndStockReport(Business $business, ReportFilters $filters): Collection
    {
        [$fromUtc, $toUtc] = $filters->utcRange($business);

        $rewards = LoyaltyReward::query()
            ->with('program:id,name')
            ->where('business_id', $business->getKey())
            ->when($filters->programId !== null, fn (Builder $q) => $q->where('loyalty_program_id', $filters->programId))
            ->when($filters->rewardId !== null, fn (Builder $q) => $q->where('id', $filters->rewardId))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $redemptionsByReward = $this->redemptionBaseQuery($business, $filters, $fromUtc, $toUtc)
            ->selectRaw('loyalty_reward_id, status, COUNT(*) as total_count, COALESCE(SUM(stamps_charged), 0) as total_stamps')
            ->groupBy('loyalty_reward_id', 'status')
            ->get()
            ->groupBy('loyalty_reward_id');

        return $rewards->map(function (LoyaltyReward $reward) use ($redemptionsByReward): array {
            $rows = $redemptionsByReward->get($reward->getKey(), collect());
            $byStatus = $rows->keyBy('status');

            $confirmed = (int) ($byStatus[RedemptionStatus::Confirmed->value]->total_count ?? 0);
            $fulfilled = (int) ($byStatus[RedemptionStatus::Fulfilled->value]->total_count ?? 0);
            $cancelled = (int) ($byStatus[RedemptionStatus::Cancelled->value]->total_count ?? 0);
            $stampsCharged = (int) ($byStatus[RedemptionStatus::Confirmed->value]->total_stamps ?? 0)
                + (int) ($byStatus[RedemptionStatus::Fulfilled->value]->total_stamps ?? 0);

            $remaining = $reward->stock_quantity !== null
                ? max(0, (int) $reward->stock_quantity - (int) $reward->redeemed_quantity)
                : null;

            return [
                'reward_id' => (int) $reward->getKey(),
                'reward_name' => $reward->name,
                'program_name' => $reward->program?->name ?? '—',
                'status' => $reward->status->label(),
                'stamp_cost' => (int) $reward->stamp_cost,
                'stock_quantity' => $reward->stock_quantity,
                'redeemed_quantity' => (int) $reward->redeemed_quantity,
                'remaining_stock' => $remaining,
                'period_confirmed' => $confirmed,
                'period_fulfilled' => $fulfilled,
                'period_cancelled' => $cancelled,
                'period_stamps_charged' => $stampsCharged,
            ];
        });
    }

    /**
     * Build a tenant-scoped member segment query.
     *
     * @return Builder<Membership>
     */
    public function memberSegmentQuery(Business $business, string $segment = 'all', string $search = ''): Builder
    {
        $query = Membership::query()
            ->where('business_id', $business->getKey())
            ->with(['customer', 'loyaltyWallets' => fn ($q) => $q->where('business_id', $business->getKey())])
            ->orderByDesc('joined_at');

        match ($segment) {
            'active' => $query->where('status', MembershipStatus::Active->value),
            'with_stamps' => $query->whereHas('loyaltyWallets', fn (Builder $q) => $q
                ->where('business_id', $business->getKey())
                ->where('balance_stamps', '>', 0)),
            'no_transactions' => $query->whereDoesntHave('transactions', fn (Builder $q) => $q
                ->where('business_id', $business->getKey())),
            'new_30d' => $query->where('joined_at', '>=', now()->subDays(30)),
            default => null,
        };

        $term = trim($search);

        if ($term !== '') {
            $like = '%'.$term.'%';

            $query->where(function (Builder $q) use ($like): void {
                $q->where('member_number', 'like', $like)
                    ->orWhereHas('customer', function (Builder $customerQuery) use ($like): void {
                        $customerQuery->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhere('phone', 'like', $like);
                    });
            });
        }

        return $query;
    }

    /**
     * @return Builder<RewardRedemption>
     */
    private function redemptionBaseQuery(
        Business $business,
        ReportFilters $filters,
        ?CarbonImmutable $fromUtc,
        ?CarbonImmutable $toUtc,
    ): Builder {
        return RewardRedemption::query()
            ->where('business_id', $business->getKey())
            ->when($fromUtc !== null, fn (Builder $q) => $q->where('requested_at', '>=', $fromUtc))
            ->when($toUtc !== null, fn (Builder $q) => $q->where('requested_at', '<=', $toUtc))
            ->when($filters->programId !== null, fn (Builder $q) => $q->where('loyalty_program_id', $filters->programId))
            ->when($filters->rewardId !== null, fn (Builder $q) => $q->where('loyalty_reward_id', $filters->rewardId))
            ->when($filters->status !== null, fn (Builder $q) => $q->where('status', $filters->status))
            ->when($filters->staffUserId !== null, fn (Builder $q) => $q->where('confirmed_by_user_id', $filters->staffUserId));
    }
}
