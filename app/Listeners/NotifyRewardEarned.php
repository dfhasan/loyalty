<?php

namespace App\Listeners;

use App\Events\RewardEarned;
use App\Notifications\RewardEarnedNotification;

class NotifyRewardEarned
{
    public function handle(RewardEarned $event): void
    {
        $customer = $event->card->customer;
        if ($customer && ! $customer->trashed() && filled($customer->email)) {
            $customer->notify(new RewardEarnedNotification($event->card, $event->reward));
        }
    }
}
