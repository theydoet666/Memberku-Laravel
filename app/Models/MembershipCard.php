<?php

namespace App\Models;

use Database\Factories\MembershipCardFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MembershipCard extends Model
{
    /** @use HasFactory<MembershipCardFactory> */
    use HasFactory;

    protected $fillable = [
        'business_id',
        'membership_id',
        'public_code',
        'public_code_hash',
        'issued_at',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'public_code' => 'encrypted',
            'issued_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }
}
