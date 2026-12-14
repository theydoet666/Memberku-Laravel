<?php

namespace App\Domain\Loyalty\Stamps;

final readonly class StampEvaluation
{
    /**
     * @param  list<StampRuleResult>  $breakdown
     * @param  array<string, mixed>  $snapshot
     */
    public function __construct(
        public int $stamps,
        public bool $capApplied,
        public array $breakdown,
        public array $snapshot,
        public ?string $reason = null,
    ) {}

    public function isApplicable(): bool
    {
        return $this->reason === null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function breakdownArray(): array
    {
        return array_map(
            static fn (StampRuleResult $result): array => $result->toArray(),
            $this->breakdown,
        );
    }
}
