<?php

namespace App\Notifications;

use App\Models\LoyaltyCard;
use App\Support\Locale;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Someone enrolled with contact details that already belong to a customer. The card link goes to
 * the address on file (never to the browser that asked), so typing a phone number reveals nothing.
 */
class CardLinkNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public LoyaltyCard $card) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $locale = method_exists($notifiable, 'preferredLocale') ? ($notifiable->preferredLocale() ?? Locale::DEFAULT) : Locale::DEFAULT;
        $business = $this->card->business;

        return (new MailMessage)
            ->subject(__('Your loyalty card at :business', ['business' => $business->name], $locale))
            ->line(__('Someone asked to join the :business loyalty program with your details. Here is the link to your card.', ['business' => $business->name], $locale))
            ->action(__('View my card', [], $locale), url('/c/'.$this->card->publicToken()))
            ->line(__('If this was not you, you can ignore this email.', [], $locale))
            ->salutation($business->name);
    }
}
