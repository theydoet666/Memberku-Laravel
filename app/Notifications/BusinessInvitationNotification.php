<?php

namespace App\Notifications;

use App\Models\BusinessInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BusinessInvitationNotification extends Notification
{
    use Queueable;

    public function __construct(
        public BusinessInvitation $invitation,
        public string $token,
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
        $business = $this->invitation->business;
        $businessName = $business?->name ?? 'usaha';

        return (new MailMessage)
            ->subject('Undangan bergabung dengan '.$businessName.' — MEMBERKU')
            ->greeting('Halo '.$notifiable->name.'!')
            ->line(($this->invitation->inviter?->name ?? 'Owner').' mengundang Anda untuk bergabung dengan '.$businessName.'.')
            ->line('Role yang ditawarkan: '.$this->invitation->role->label().'.')
            ->action('Lihat undangan', route('invitations.show', ['token' => $this->token]))
            ->line('Undangan berlaku sampai '.$this->invitation->expires_at->timezone('Asia/Jakarta')->format('d M Y H:i').' WIB.')
            ->line('Abaikan email ini jika Anda tidak merasa diundang.');
    }
}
