<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SuspiciousLoginAttempt extends Notification
{
    use Queueable;

    public function __construct(
        public int $attempts,
        public string $ip,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Suspicious Login Attempt')
            ->line("We detected {$this->attempts} failed login attempts on your account.")
            ->line("IP address: {$this->ip}")
            ->line('If this was you, you can safely ignore this message.')
            ->line('If this was not you, please change your password immediately.');
    }
}
