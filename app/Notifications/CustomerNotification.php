<?php

namespace App\Notifications;

use App\Domain\Notifications\Enums\NotificationType;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CustomerNotification extends Notification
{
    use Queueable;

    public function __construct(
        public NotificationType $type,
        public string $title,
        public string $body,
        public ?string $businessName = null,
        public ?string $url = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $context = $this->businessName !== null ? ' · '.$this->businessName : '';

        return (new MailMessage)
            ->subject($this->title.$context.' — MEMBERKU')
            ->greeting('Halo '.$notifiable->name.'!')
            ->line($this->body)
            ->when($this->url !== null, function (MailMessage $mail): void {
                $mail->action('Lihat di MEMBERKU', $this->url);
            });
    }
}
