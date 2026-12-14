<?php

namespace App\Domain\Loyalty;

use App\Models\LoyaltyProgram;
use App\Models\LoyaltyStampRule;

/**
 * Builds the immutable JSON snapshot of a program and its rules. The same
 * structure is stored on program versions and, later, on transactions so past
 * stamp calculations stay explainable after configuration changes.
 */
class LoyaltyProgramSnapshot
{
    /**
     * @param  iterable<LoyaltyStampRule>  $rules
     * @return array<string, mixed>
     */
    public function make(LoyaltyProgram $program, iterable $rules): array
    {
        $ruleSnapshots = [];

        foreach ($rules as $rule) {
            $ruleSnapshots[] = $this->rule($rule);
        }

        usort(
            $ruleSnapshots,
            static fn (array $a, array $b): int => [$a['priority'], $a['id']] <=> [$b['priority'], $b['id']],
        );

        return [
            'program_id' => $program->getKey(),
            'program_version' => (int) $program->current_version,
            'program' => [
                'id' => $program->getKey(),
                'name' => $program->name,
                'status' => $program->status->value,
                'starts_at' => $program->starts_at?->toIso8601String(),
                'ends_at' => $program->ends_at?->toIso8601String(),
                'timezone' => $program->timezone,
                'accumulation_mode' => $program->accumulation_mode->value,
                'expiry_mode' => $program->expiry_mode->value,
                'expiry_days' => $program->expiry_days,
                'expiry_at' => $program->expiry_at?->toIso8601String(),
                'stacking_mode' => $program->stacking_mode->value,
                'priority' => (int) $program->priority,
                'minimum_transaction_amount' => $program->minimum_transaction_amount,
                'max_stamps_per_transaction' => $program->max_stamps_per_transaction,
            ],
            'rules' => $ruleSnapshots,
            'captured_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rule(LoyaltyStampRule $rule): array
    {
        return [
            'id' => $rule->getKey(),
            'name' => $rule->name,
            'rule_type' => $rule->rule_type->value,
            'priority' => (int) $rule->priority,
            'is_active' => (bool) $rule->is_active,
            'minimum_amount' => $rule->minimum_amount,
            'amount_step' => $rule->amount_step,
            'stamps_per_step' => $rule->stamps_per_step,
            'stamps_per_transaction' => $rule->stamps_per_transaction,
            'max_stamps_per_transaction' => $rule->max_stamps_per_transaction,
            'rounding' => $rule->rounding->value,
            'item_rule_json' => $rule->item_rule_json,
            'valid_from' => $rule->valid_from?->toIso8601String(),
            'valid_until' => $rule->valid_until?->toIso8601String(),
            'version' => (int) $rule->version,
        ];
    }
}
