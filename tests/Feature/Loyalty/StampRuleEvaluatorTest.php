<?php

namespace Tests\Feature\Loyalty;

use App\Domain\Loyalty\Enums\ProgramStatus;
use App\Domain\Loyalty\Enums\RoundingMode;
use App\Domain\Loyalty\Enums\RuleType;
use App\Domain\Loyalty\Enums\StackingMode;
use App\Domain\Loyalty\StampRuleEvaluator;
use App\Domain\Loyalty\Stamps\StampContext;
use App\Domain\Loyalty\Stamps\StampEvaluation;
use App\Domain\Loyalty\Stamps\StampItem;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyStampRule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StampRuleEvaluatorTest extends TestCase
{
    use RefreshDatabase;

    private function evaluator(): StampRuleEvaluator
    {
        return app(StampRuleEvaluator::class);
    }

    private function evaluate(LoyaltyProgram $program, StampContext $context): StampEvaluation
    {
        return $this->evaluator()->evaluate(
            $program,
            $program->rulesInEvaluationOrder(),
            $context,
        );
    }

    private function activeProgram(array $attributes = []): LoyaltyProgram
    {
        return LoyaltyProgram::factory()->active()->create($attributes);
    }

    public function test_per_transaction_rule_awards_its_stamp_amount(): void
    {
        $program = $this->activeProgram();

        LoyaltyStampRule::factory()->forProgram($program)->create([
            'stamps_per_transaction' => 2,
        ]);

        $evaluation = $this->evaluate($program, new StampContext('10000'));

        $this->assertSame(2, $evaluation->stamps);
        $this->assertTrue($evaluation->isApplicable());
        $this->assertCount(1, $evaluation->breakdown);
        $this->assertTrue($evaluation->breakdown[0]->awarded);
    }

    public function test_per_transaction_rule_respects_its_minimum_amount(): void
    {
        $program = $this->activeProgram();

        LoyaltyStampRule::factory()->forProgram($program)->create([
            'stamps_per_transaction' => 1,
            'minimum_amount' => '50000',
        ]);

        $this->assertSame(1, $this->evaluate($program, new StampContext('50000'))->stamps);
        $this->assertSame(0, $this->evaluate($program, new StampContext('49999'))->stamps);
    }

    public function test_program_minimum_transaction_amount_blocks_all_stamps(): void
    {
        $program = $this->activeProgram(['minimum_transaction_amount' => '25000']);

        LoyaltyStampRule::factory()->forProgram($program)->create([
            'stamps_per_transaction' => 3,
        ]);

        $evaluation = $this->evaluate($program, new StampContext('24999'));

        $this->assertSame(0, $evaluation->stamps);
        $this->assertSame('below_minimum_transaction', $evaluation->reason);
    }

    public function test_amount_threshold_floors_partial_steps(): void
    {
        $program = $this->activeProgram();

        LoyaltyStampRule::factory()->forProgram($program)->amountThreshold('50000', 1)->create([
            'rounding' => RoundingMode::Floor->value,
        ]);

        $this->assertSame(1, $this->evaluate($program, new StampContext('99999'))->stamps);
        $this->assertSame(2, $this->evaluate($program, new StampContext('100000'))->stamps);
        $this->assertSame(0, $this->evaluate($program, new StampContext('49999'))->stamps);
    }

    public function test_amount_threshold_supports_round_and_ceil(): void
    {
        $program = $this->activeProgram();

        LoyaltyStampRule::factory()->forProgram($program)->amountThreshold('50000', 2)->create([
            'rounding' => RoundingMode::Round->value,
        ]);

        $this->assertSame(2, $this->evaluate($program, new StampContext('74000'))->stamps);
        $this->assertSame(4, $this->evaluate($program, new StampContext('75000'))->stamps);

        LoyaltyStampRule::query()->where('loyalty_program_id', $program->getKey())->update([
            'rounding' => RoundingMode::Ceil->value,
        ]);

        $this->assertSame(4, $this->evaluate($program, new StampContext('51000'))->stamps);
    }

    public function test_rule_level_cap_limits_stamps_from_one_rule(): void
    {
        $program = $this->activeProgram();

        LoyaltyStampRule::factory()->forProgram($program)->amountThreshold('10000', 1)->create([
            'max_stamps_per_transaction' => 3,
        ]);

        $evaluation = $this->evaluate($program, new StampContext('100000'));

        $this->assertSame(3, $evaluation->stamps);
        $this->assertSame(3, $evaluation->breakdown[0]->cappedAt);
    }

    public function test_item_based_rule_awards_per_line_and_per_quantity(): void
    {
        $program = $this->activeProgram();

        LoyaltyStampRule::factory()->forProgram($program)->itemBased([
            ['code' => 'KOPI', 'name' => 'Kopi', 'stamps' => 1, 'basis' => 'line'],
            ['code' => 'BEANS', 'name' => 'Biji Kopi', 'stamps' => 2, 'basis' => 'quantity'],
        ])->create();

        $evaluation = $this->evaluate($program, new StampContext('50000', [
            new StampItem('KOPI', 'Kopi Susu', '1'),
            new StampItem('BEANS', 'Biji Kopi', '3'),
            new StampItem('ROTI', 'Roti', '5'),
        ]));

        $this->assertSame(7, $evaluation->stamps);
    }

    public function test_item_based_rule_awards_nothing_for_unlisted_items(): void
    {
        $program = $this->activeProgram();

        LoyaltyStampRule::factory()->forProgram($program)->itemBased()->create();

        $evaluation = $this->evaluate($program, new StampContext('50000', [
            new StampItem('ROTI', 'Roti', '1'),
        ]));

        $this->assertSame(0, $evaluation->stamps);
        $this->assertSame([], $evaluation->breakdown);
    }

    public function test_highest_only_stacking_awards_a_single_best_rule(): void
    {
        $program = $this->activeProgram(['stacking_mode' => StackingMode::HighestOnly->value]);

        LoyaltyStampRule::factory()->forProgram($program)->create([
            'priority' => 10,
            'stamps_per_transaction' => 2,
        ]);
        LoyaltyStampRule::factory()->forProgram($program)->create([
            'priority' => 20,
            'stamps_per_transaction' => 5,
        ]);

        $evaluation = $this->evaluate($program, new StampContext('50000'));

        $this->assertSame(5, $evaluation->stamps);
        $this->assertSame([false, true], array_map(
            static fn ($result): bool => $result->awarded,
            $evaluation->breakdown,
        ));
    }

    public function test_sum_stacking_adds_rules_and_applies_program_cap(): void
    {
        $program = $this->activeProgram([
            'stacking_mode' => StackingMode::Sum->value,
            'max_stamps_per_transaction' => 4,
        ]);

        LoyaltyStampRule::factory()->forProgram($program)->create(['stamps_per_transaction' => 3]);
        LoyaltyStampRule::factory()->forProgram($program)->create(['stamps_per_transaction' => 3]);

        $evaluation = $this->evaluate($program, new StampContext('50000'));

        $this->assertSame(4, $evaluation->stamps);
        $this->assertTrue($evaluation->capApplied);
    }

    public function test_priority_stacking_uses_lowest_priority_number(): void
    {
        $program = $this->activeProgram(['stacking_mode' => StackingMode::Priority->value]);

        LoyaltyStampRule::factory()->forProgram($program)->create([
            'priority' => 5,
            'stamps_per_transaction' => 1,
        ]);
        LoyaltyStampRule::factory()->forProgram($program)->create([
            'priority' => 90,
            'stamps_per_transaction' => 9,
        ]);

        $evaluation = $this->evaluate($program, new StampContext('50000'));

        $this->assertSame(1, $evaluation->stamps);
    }

    public function test_inactive_rule_is_ignored(): void
    {
        $program = $this->activeProgram();

        LoyaltyStampRule::factory()->forProgram($program)->inactive()->create([
            'stamps_per_transaction' => 5,
        ]);

        $this->assertSame(0, $this->evaluate($program, new StampContext('50000'))->stamps);
    }

    public function test_rule_outside_its_validity_window_is_ignored(): void
    {
        $program = $this->activeProgram();

        LoyaltyStampRule::factory()->forProgram($program)->create([
            'stamps_per_transaction' => 2,
            'valid_from' => '2026-01-01 00:00:00',
            'valid_until' => '2026-01-31 23:59:59',
        ]);

        $inside = new StampContext('10000', [], CarbonImmutable::parse('2026-01-15 12:00:00'));
        $outside = new StampContext('10000', [], CarbonImmutable::parse('2026-02-01 12:00:00'));

        $this->assertSame(2, $this->evaluate($program, $inside)->stamps);
        $this->assertSame(0, $this->evaluate($program, $outside)->stamps);
    }

    public function test_inactive_program_gives_no_stamps(): void
    {
        $program = LoyaltyProgram::factory()->create(['status' => ProgramStatus::Draft->value]);

        LoyaltyStampRule::factory()->forProgram($program)->create(['stamps_per_transaction' => 3]);

        $evaluation = $this->evaluate($program, new StampContext('50000'));

        $this->assertSame(0, $evaluation->stamps);
        $this->assertSame('program_inactive', $evaluation->reason);
    }

    public function test_transaction_outside_program_period_gives_no_stamps(): void
    {
        $program = $this->activeProgram([
            'starts_at' => '2026-01-01 00:00:00',
            'ends_at' => '2026-01-31 23:59:59',
        ]);

        LoyaltyStampRule::factory()->forProgram($program)->create(['stamps_per_transaction' => 1]);

        $evaluation = $this->evaluate(
            $program,
            new StampContext('10000', [], CarbonImmutable::parse('2026-02-01 00:00:00')),
        );

        $this->assertSame(0, $evaluation->stamps);
        $this->assertSame('outside_program_period', $evaluation->reason);
    }

    public function test_evaluation_snapshot_contains_program_and_rules(): void
    {
        $program = $this->activeProgram(['name' => 'Stamp Kopi']);

        LoyaltyStampRule::factory()->forProgram($program)->create([
            'name' => 'Satu stamp per transaksi',
            'rule_type' => RuleType::PerTransaction->value,
        ]);

        $evaluation = $this->evaluate($program, new StampContext('15000'));

        $this->assertSame($program->getKey(), $evaluation->snapshot['program_id']);
        $this->assertSame('Stamp Kopi', $evaluation->snapshot['program']['name']);
        $this->assertCount(1, $evaluation->snapshot['rules']);
        $this->assertSame('Satu stamp per transaksi', $evaluation->snapshot['rules'][0]['name']);
    }
}
