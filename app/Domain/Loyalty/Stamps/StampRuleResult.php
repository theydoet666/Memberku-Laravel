<?php

namespace App\Domain\Loyalty\Stamps;

final readonly class StampRuleResult
{
    public function __construct(
        public ?int $ruleId,
        public string $ruleName,
        public string $ruleType,
        public int $priority,
        public int $stamps,
        public bool $awarded,
        public ?int $cappedAt = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'rule_id' => $this->ruleId,
            'rule_name' => $this->ruleName,
            'rule_type' => $this->ruleType,
            'priority' => $this->priority,
            'stamps' => $this->stamps,
            'awarded' => $this->awarded,
            'capped_at' => $this->cappedAt,
        ];
    }
}
