<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AdminPasswordResetNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $url,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Reset your Lars Möller administration password')
            ->view([
                'mail.admin-password-reset',
                'mail.admin-password-reset-text',
            ], [
                'resetUrl' => $this->url,
                'minutes' => (int) config('auth.passwords.users.expire', 30),
            ]);
    }
}
