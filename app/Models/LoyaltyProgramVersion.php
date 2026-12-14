<?php

namespace App\Models;

use Database\Factories\LoyaltyProgramVersionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Immutable configuration snapshot. Rows are created by the service and are
 * never updated, so past transactions can always resolve the rule they used.
 */
class LoyaltyProgramVersion extends Model
{
    /** @use HasFactory<LoyaltyProgramVersionFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'business_id',
        'loyalty_program_id',
        'version_number',
        'snapshot',
        'created_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'snapshot' => 'array',
            'created_by' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(LoyaltyProgram::class, 'loyalty_program_id');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
