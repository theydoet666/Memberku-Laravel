<?php

namespace App\Domain\Loyalty;

use App\Domain\Loyalty\Enums\RuleType;
use App\Domain\Loyalty\Enums\StackingMode;
use App\Domain\Loyalty\Stamps\StampContext;
use App\Domain\Loyalty\Stamps\StampEvaluation;
use App\Domain\Loyalty\Stamps\StampItem;
use App\Domain\Loyalty\Stamps\StampRuleResult;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyStampRule;

/**
 * Pure stamp calculation. It never reads request input for stamp totals and
 * never writes to the database, so Phase 06 can call it inside a transaction.
 */
class StampRuleEvaluator
{
    public function __construct(private LoyaltyProgramSnapshot $snapshot) {}

    /**
     * @param  iterable<LoyaltyStampRule>  $rules
     */
    public function evaluate(LoyaltyProgram $program, iterable $rules, StampContext $context): StampEvaluation
    {
        $ruleList = [];

        foreach ($rules as $rule) {
            if ($rule instanceof LoyaltyStampRule) {
                $ruleList[] = $rule;
            }
        }

        $snapshot = $this->snapshot->make($program, $ruleList);
        $occurredAt = $context->occurredAt();

        if (! $program->isActive()) {
            return new StampEvaluation(0, false, [], $snapshot, 'program_inactive');
        }

        if (! $program->isWithinPeriod($occurredAt)) {
            return new StampEvaluation(0, false, [], $snapshot, 'outside_program_period');
        }

        $amount = $context->normalizedAmount();

        if (
            $program->minimum_transaction_amount !== null
            && bccomp($amount, (string) $program->minimum_transaction_amount, 2) < 0
        ) {
            return new StampEvaluation(0, false, [], $snapshot, 'below_minimum_transaction');
        }

        $results = [];

        foreach ($ruleList as $rule) {
            if (! $rule->isCurrentlyValid($occurredAt)) {
                continue;
            }

            $result = $this->stampsForRule($rule, $context, $amount);

            if ($result !== null) {
                $results[] = $result;
            }
        }

        if ($results === []) {
            return new StampEvaluation(0, false, [], $snapshot);
        }

        $results = $this->applyStacking($program->stacking_mode, $results);

        $stamps = 0;

        foreach ($results as $result) {
            if ($result->awarded) {
                $stamps += $result->stamps;
            }
        }

        $capApplied = false;
        $programCap = $program->max_stamps_per_transaction;

        if ($programCap !== null && $stamps > $programCap) {
            $stamps = $programCap;
            $capApplied = true;
        }

        return new StampEvaluation($stamps, $capApplied, $results, $snapshot);
    }

    private function stampsForRule(
        LoyaltyStampRule $rule,
        StampContext $context,
        string $amount,
    ): ?StampRuleResult {
        if ($rule->minimum_amount !== null && bccomp($amount, (string) $rule->minimum_amount, 2) < 0) {
            return null;
        }

        $stamps = match ($rule->rule_type) {
            RuleType::PerTransaction => (int) $rule->stamps_per_transaction,
            RuleType::AmountThreshold => $this->thresholdStamps($rule, $amount),
            RuleType::ItemBased => $this->itemStamps($rule, $context->items),
        };

        if ($stamps <= 0) {
            return null;
        }

        $cappedAt = null;
        $cap = $rule->max_stamps_per_transaction;

        if ($cap !== null && $stamps > $cap) {
            $stamps = $cap;
            $cappedAt = $cap;
        }

        return new StampRuleResult(
            $rule->getKey(),
            $rule->name,
            $rule->rule_type->value,
            (int) $rule->priority,
            $stamps,
            false,
            $cappedAt,
        );
    }

    private function thresholdStamps(LoyaltyStampRule $rule, string $amount): int
    {
        $step = (string) $rule->amount_step;

        if ($rule->amount_step === null || bccomp($step, '0', 2) <= 0) {
            return 0;
        }

        if ($rule->stamps_per_step === null || $rule->stamps_per_step < 1) {
            return 0;
        }

        $ratio = (float) bcdiv($amount, $step, 8);
        $steps = $rule->rounding->apply($ratio);

        return $steps * (int) $rule->stamps_per_step;
    }

    /**
     * @param  list<StampItem>  $items
     */
    private function itemStamps(LoyaltyStampRule $rule, array $items): int
    {
        $configured = $rule->item_rule_json['items'] ?? [];

        if (! is_array($configured) || $configured === []) {
            return 0;
        }

        $stamps = 0;

        foreach ($configured as $config) {
            if (! is_array($config)) {
                continue;
            }

            $code = mb_strtolower(trim((string) ($config['code'] ?? '')));
            $name = mb_strtolower(trim((string) ($config['name'] ?? '')));

            if ($code === '' && $name === '') {
                continue;
            }

            $perItem = max(1, (int) ($config['stamps'] ?? 1));
            $basis = ($config['basis'] ?? 'line') === 'quantity' ? 'quantity' : 'line';

            foreach ($items as $item) {
                if (! $item instanceof StampItem) {
                    continue;
                }

                $matches = ($code !== '' && $item->normalizedCode() === $code)
                    || ($name !== '' && $item->normalizedName() === $name);

                if (! $matches) {
                    continue;
                }

                $stamps += $basis === 'quantity'
                    ? (int) ceil($perItem * $item->normalizedQuantity())
                    : $perItem;
            }
        }

        return $stamps;
    }

    /**
     * @param  list<StampRuleResult>  $results
     * @return list<StampRuleResult>
     */
    private function applyStacking(StackingMode $mode, array $results): array
    {
        $awardedIndex = 0;

        if ($mode === StackingMode::HighestOnly) {
            foreach ($results as $index => $result) {
                if ($result->stamps > $results[$awardedIndex]->stamps) {
                    $awardedIndex = $index;
                }
            }
        }

        if ($mode === StackingMode::Priority) {
            foreach ($results as $index => $result) {
                if ($result->priority < $results[$awardedIndex]->priority) {
                    $awardedIndex = $index;
                }
            }
        }

        return array_map(
            function (StampRuleResult $result, int $index) use ($mode, $awardedIndex): StampRuleResult {
                $awarded = $mode === StackingMode::Sum || $index === $awardedIndex;

                return new StampRuleResult(
                    $result->ruleId,
                    $result->ruleName,
                    $result->ruleType,
                    $result->priority,
                    $result->stamps,
                    $awarded,
                    $result->cappedAt,
                );
            },
            $results,
            array_keys($results),
        );
    }
}
