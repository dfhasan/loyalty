<?php

namespace App\Notifications;

use App\Enums\BusinessRole;
use App\Support\Locale;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Invite link for a new team member, in the business's default language. */
class EmployeeInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $businessName,
        public string $token,
        public BusinessRole $role,
        public string $language = Locale::DEFAULT,
        public ?string $inviterName = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $l = $this->language;

        return (new MailMessage)
            ->subject(__('You are invited to join :business', ['business' => $this->businessName], $l))
            ->greeting(__('Hello!', [], $l))
            ->line($this->inviterName
                ? __(':name invited you to join :business as :role.', ['name' => $this->inviterName, 'business' => $this->businessName, 'role' => __(ucfirst($this->role->value), [], $l)], $l)
                : __('You are invited to join :business as :role.', ['business' => $this->businessName, 'role' => __(ucfirst($this->role->value), [], $l)], $l))
            ->action(__('Accept invitation', [], $l), route('invitations.accept', $this->token))
            ->line(__('This link works once and expires in 7 days.', [], $l))
            ->line(__('If you were not expecting this, you can ignore this email.', [], $l));
    }
}
