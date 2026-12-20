<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// Not queued: a queued job would store the plain invitation token in the jobs table.
class UserInvited extends Notification
{
    public function __construct(public string $url) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('You have been invited to Zentra')
            ->greeting("Hello {$notifiable->name},")
            ->line('An administrator created a Zentra account for you. Set your password to activate it.')
            ->action('Accept invitation', $this->url)
            ->line('This link works once and expires in 72 hours.');
    }
}
