<?php

namespace App\Models;

use Database\Factories\CustomerProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerProfile extends Model
{
    /** @use HasFactory<CustomerProfileFactory> */
    use HasFactory;

    protected $fillable = [
        'birth_date',
        'gender',
        'address',
        'avatar_path',
        'marketing_consent_at',
        'privacy_accepted_at',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'marketing_consent_at' => 'datetime',
            'privacy_accepted_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
