<?php

namespace App\Domain\Platform\Enums;

enum SubscriptionEventSource: string
{
    case Manual = 'manual';
    case System = 'system';
    case Command = 'command';
    case Webhook = 'webhook';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Manual',
            self::System => 'Sistem',
            self::Command => 'Command',
            self::Webhook => 'Webhook',
        };
    }
}
