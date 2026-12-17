<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class AdminInvitationNotification extends Notification
{
    public function __construct(#[\SensitiveParameter] private readonly string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Invitation to the administration area'))
            ->line(__('You have been invited to the administration area. This single-use invitation expires in 48 hours.'))
            ->action(__('Accept invitation'), $this->url)
            ->line(__('If you were not expecting this invitation, you can ignore this message.'));
    }
}
