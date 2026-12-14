<?php

namespace App\Domain\Notifications;

use App\Domain\Notifications\Enums\NotificationType;

/**
 * Per-account notification preferences. A category is enabled when its value
 * is present in the corresponding channel list. The default is every category
 * enabled for both channels.
 */
final class NotificationPreferences
{
    /**
     * @param  list<string>  $inApp
     * @param  list<string>  $email
     */
    private function __construct(
        private array $inApp,
        private array $email,
    ) {}

    public static function defaults(): self
    {
        $all = array_map(
            static fn (NotificationType $type): string => $type->value,
            NotificationType::categories(),
        );

        return new self($all, $all);
    }

    /**
     * @param  array<string, mixed>|null  $value
     */
    public static function fromArray(?array $value): self
    {
        $defaults = self::defaults();
        $valid = array_map(
            static fn (NotificationType $type): string => $type->value,
            NotificationType::categories(),
        );

        if ($value === null) {
            return $defaults;
        }

        $inApp = self::filterValid($value['in_app'] ?? null, $valid, $defaults->inApp);
        $email = self::filterValid($value['email'] ?? null, $valid, $defaults->email);

        return new self($inApp, $email);
    }

    public function wantsInApp(NotificationType $type): bool
    {
        return in_array($type->value, $this->inApp, true);
    }

    public function wantsEmail(NotificationType $type): bool
    {
        return in_array($type->value, $this->email, true);
    }

    public function withInApp(NotificationType $type, bool $enabled): self
    {
        return new self(
            self::toggle($this->inApp, $type->value, $enabled),
            $this->email,
        );
    }

    public function withEmail(NotificationType $type, bool $enabled): self
    {
        return new self(
            $this->inApp,
            self::toggle($this->email, $type->value, $enabled),
        );
    }

    /**
     * @return list<string>
     */
    public function inApp(): array
    {
        return $this->inApp;
    }

    /**
     * @return list<string>
     */
    public function email(): array
    {
        return $this->email;
    }

    /**
     * @return array{in_app: list<string>, email: list<string>}
     */
    public function toArray(): array
    {
        return [
            'in_app' => array_values($this->inApp),
            'email' => array_values($this->email),
        ];
    }

    /**
     * @param  list<string>  $valid
     * @param  list<string>  $fallback
     * @return list<string>
     */
    private static function filterValid(mixed $value, array $valid, array $fallback): array
    {
        if (! is_array($value)) {
            return $fallback;
        }

        $filtered = array_values(array_filter(
            array_map('strval', $value),
            static fn (string $item): bool => in_array($item, $valid, true),
        ));

        return $filtered === [] ? [] : $filtered;
    }

    /**
     * @param  list<string>  $current
     * @return list<string>
     */
    private static function toggle(array $current, string $value, bool $enabled): array
    {
        $current = array_values(array_diff($current, [$value]));

        if ($enabled) {
            $current[] = $value;
        }

        sort($current);

        return $current;
    }
}
