<?php

namespace App\Notifications;

use App\Models\LoyaltyCard;
use App\Models\LoyaltyReward;
use App\Support\Locale;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Transactional mail when a stamp completes a card. Written in the customer's language. */
class RewardEarnedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public LoyaltyCard $card, public LoyaltyReward $reward) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $locale = method_exists($notifiable, 'preferredLocale') ? ($notifiable->preferredLocale() ?? Locale::DEFAULT) : Locale::DEFAULT;
        $business = $this->card->business;
        $title = (string) ($this->reward->getTranslation('title', $locale, false) ?: $this->reward->getTranslation('title', Locale::DEFAULT, false));

        $mail = (new MailMessage)
            ->subject(__('Your reward at :business is ready', ['business' => $business->name], $locale))
            ->greeting(__('Congratulations!', [], $locale))
            ->line(__('You earned: :reward. Show your card to redeem it.', ['reward' => $title], $locale))
            ->action(__('View my card', [], $locale), url('/c/'.$this->card->publicToken()));

        if ($this->reward->expires_at) {
            $mail->line(__('Redeem it before :date.', ['date' => $this->reward->expires_at->locale($locale)->isoFormat('LL')], $locale));
        }

        return $mail->salutation($business->name);
    }
}
