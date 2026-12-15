<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformHeartbeat extends Model
{
    protected $fillable = [
        'name',
        'last_seen_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
            'metadata' => 'array',
        ];
    }
}
