<?php

namespace App\Domain\Notifications\Enums;

enum NotificationType: string
{
    case TransactionCompleted = 'transaction_completed';
    case MembershipStatusChanged = 'membership_status_changed';
    case RedemptionConfirmed = 'redemption_confirmed';
    case RedemptionFulfilled = 'redemption_fulfilled';
    case RedemptionCancelled = 'redemption_cancelled';
    case RedemptionExpired = 'redemption_expired';
    case StampsExpired = 'stamps_expired';
    case SubscriptionStatusChanged = 'subscription_status_changed';

    public function label(): string
    {
        return match ($this) {
            self::TransactionCompleted => 'Transaksi selesai',
            self::MembershipStatusChanged => 'Status keanggotaan berubah',
            self::RedemptionConfirmed => 'Penukaran dikonfirmasi',
            self::RedemptionFulfilled => 'Penukaran diserahkan',
            self::RedemptionCancelled => 'Penukaran dibatalkan',
            self::RedemptionExpired => 'Penukaran kedaluwarsa',
            self::StampsExpired => 'Stamp kedaluwarsa',
            self::SubscriptionStatusChanged => 'Status langganan usaha',
        };
    }

    /**
     * @return list<NotificationType>
     */
    public static function categories(): array
    {
        return self::cases();
    }
}
