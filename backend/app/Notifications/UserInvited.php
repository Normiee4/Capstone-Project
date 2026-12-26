<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// Not queued: a queued job would store the plain invitation token in the jobs table.
class UserInvited extends Notification
{
    private const ROLE_LABELS = [
        'super_admin' => 'Super Admin',
        'dept_head' => 'Department Head',
        'employee' => 'Employee',
    ];

    public function __construct(public string $url) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $role = $notifiable->role?->role_name;

        return (new MailMessage)
            ->subject('You have been invited to the iFixz workspace')
            ->view(
                ['emails.invitation', 'emails.invitation-text'],
                [
                    'name' => $notifiable->name,
                    'email' => $notifiable->email,
                    'department' => $notifiable->department?->department_name,
                    'role' => $role ? (self::ROLE_LABELS[$role] ?? ucwords(str_replace('_', ' ', $role))) : null,
                    'url' => $this->url,
                    'logoUrl' => config('mail.logo_url'),
                ],
            );
    }
}
