<?php

namespace App\Models;

use Database\Factories\StampLotConsumptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StampLotConsumption extends Model
{
    /** @use HasFactory<StampLotConsumptionFactory> */
    use HasFactory;

    protected $fillable = [
        'business_id',
        'loyalty_wallet_id',
        'earn_ledger_id',
        'consumption_ledger_id',
        'consumed_stamps',
        'consumed_at',
    ];

    protected function casts(): array
    {
        return [
            'consumed_stamps' => 'integer',
            'consumed_at' => 'datetime',
        ];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(LoyaltyWallet::class, 'loyalty_wallet_id');
    }

    public function earnLedger(): BelongsTo
    {
        return $this->belongsTo(StampLedger::class, 'earn_ledger_id');
    }

    public function consumptionLedger(): BelongsTo
    {
        return $this->belongsTo(StampLedger::class, 'consumption_ledger_id');
    }
}
