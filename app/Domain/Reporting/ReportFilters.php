<?php

namespace App\Domain\Reporting;

use App\Models\Business;
use Carbon\CarbonImmutable;

final class ReportFilters
{
    public function __construct(
        public readonly ?string $dateFrom = null,
        public readonly ?string $dateTo = null,
        public readonly ?int $programId = null,
        public readonly ?string $status = null,
        public readonly ?int $staffUserId = null,
        public readonly ?int $rewardId = null,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public static function fromArray(array $input): self
    {
        return new self(
            dateFrom: self::cleanString($input['date_from'] ?? null),
            dateTo: self::cleanString($input['date_to'] ?? null),
            programId: self::cleanInt($input['program_id'] ?? null),
            status: self::cleanString($input['status'] ?? null),
            staffUserId: self::cleanInt($input['staff_user_id'] ?? null),
            rewardId: self::cleanInt($input['reward_id'] ?? null),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'program_id' => $this->programId,
            'status' => $this->status,
            'staff_user_id' => $this->staffUserId,
            'reward_id' => $this->rewardId,
        ];
    }

    /**
     * Convert business-local date boundaries to UTC timestamps for querying.
     *
     * @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable}
     */
    public function utcRange(Business $business): array
    {
        $timezone = $business->timezone ?: 'Asia/Jakarta';

        $from = $this->dateFrom !== null
            ? CarbonImmutable::parse($this->dateFrom, $timezone)->startOfDay()->utc()
            : null;

        $to = $this->dateTo !== null
            ? CarbonImmutable::parse($this->dateTo, $timezone)->endOfDay()->utc()
            : null;

        return [$from, $to];
    }

    private static function cleanString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private static function cleanInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $int = (int) $value;

        return $int > 0 ? $int : null;
    }
}
