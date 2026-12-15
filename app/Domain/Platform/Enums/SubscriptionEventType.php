<?php

namespace App\Domain\Platform\Enums;

enum SubscriptionEventType: string
{
    case TrialStarted = 'trial_started';
    case Activated = 'activated';
    case PlanChanged = 'plan_changed';
    case PaymentFailed = 'payment_failed';
    case PastDue = 'past_due';
    case Suspended = 'suspended';
    case Reactivated = 'reactivated';
    case CancelScheduled = 'cancel_scheduled';
    case CancellationCleared = 'cancellation_cleared';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    case Renewed = 'renewed';
    case BillingDetailsUpdated = 'billing_details_updated';

    public function label(): string
    {
        return match ($this) {
            self::TrialStarted => 'Masa percobaan dimulai',
            self::Activated => 'Langganan diaktifkan',
            self::PlanChanged => 'Paket diubah',
            self::PaymentFailed => 'Pembayaran gagal',
            self::PastDue => 'Menunggu pembayaran',
            self::Suspended => 'Langganan ditangguhkan',
            self::Reactivated => 'Langganan diaktifkan kembali',
            self::CancelScheduled => 'Pembatalan dijadwalkan',
            self::CancellationCleared => 'Pembatalan dibatalkan',
            self::Cancelled => 'Langganan dibatalkan',
            self::Expired => 'Langganan kedaluwarsa',
            self::Renewed => 'Langganan diperpanjang',
            self::BillingDetailsUpdated => 'Referensi billing diperbarui',
        };
    }
}
