<?php

namespace App\Services\Wallet\Google;

use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\WalletPass;
use App\Services\Wallet\WalletPlatform;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class GoogleWalletPlatform implements WalletPlatform
{
    public function __construct(
        private GoogleWalletClient $client,
        private GoogleLoyaltyClassMapper $classes,
        private GoogleLoyaltyObjectMapper $objects,
    ) {}

    public function key(): string
    {
        return WalletPass::GOOGLE;
    }

    public function isConfigured(): bool
    {
        return GoogleWalletConfig::fromConfig()->isConfigured();
    }

    /** Update the object of a card that was saved to Google Wallet; optionally notify about a new reward. */
    public function sync(LoyaltyCard $card, bool $notifyReward = false): void
    {
        $wallet = WalletPass::where('card_id', $card->id)->where('platform', WalletPass::GOOGLE)->first();
        if (! $wallet || ! $this->isConfigured()) {
            return;
        }

        try {
            $this->upsertClass($card->program()->first());
            $this->upsertObject($card);

            if ($notifyReward && ($reward = $card->rewards()->latest('id')->first())) {
                $this->sendRewardMessage($card, $reward);
            }
            $wallet->forceFill(['last_synced_at' => now(), 'last_error' => null])->save();
        } catch (RuntimeException $e) {
            $wallet->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 1000)])->save();
            Log::channel('wallet')->warning('Google Wallet sync failed', ['card_id' => $card->id, 'error' => $e->getMessage()]);

            throw $e;
        }
    }

    /** Create or update the program's class. Skipped when nothing changed in the last hour. */
    public function upsertClass(LoyaltyProgram $program): void
    {
        $class = $this->classes->map($program);
        $cacheKey = 'google-wallet:class:'.$program->id.':'.md5(json_encode($class));
        if (Cache::has($cacheKey)) {
            return;
        }

        $existing = $this->client->request('GET', 'loyaltyClass/'.$class['id']);
        $existing === []
            ? $this->client->request('POST', 'loyaltyClass', $class)
            : $this->client->request('PATCH', 'loyaltyClass/'.$class['id'], $class);

        Cache::put($cacheKey, true, now()->addHour());
    }

    /** Create or update the card's object and make sure the WalletPass row exists. */
    public function upsertObject(LoyaltyCard $card): void
    {
        $object = $this->objects->map($card);

        $existing = $this->client->request('GET', 'loyaltyObject/'.$object['id']);
        $existing === []
            ? $this->client->request('POST', 'loyaltyObject', $object)
            : $this->client->request('PATCH', 'loyaltyObject/'.$object['id'], $object);

        WalletPass::updateOrCreate(
            ['card_id' => $card->id, 'platform' => WalletPass::GOOGLE],
            ['google_object_id' => $object['id'], 'last_updated_at' => now()],
        );
    }

    public function sendRewardMessage(LoyaltyCard $card, LoyaltyReward $reward): void
    {
        $locale = $card->business->default_locale ?: 'en';
        $title = (string) ($reward->getTranslation('title', $locale, false) ?: $reward->getTranslation('title', 'en', false));

        $this->client->request('POST', 'loyaltyObject/'.GoogleWalletConfig::fromConfig()->objectId($card).'/addMessage', [
            'message' => [
                'id' => 'reward-'.$reward->id,
                'header' => __('Your reward is ready!', [], $locale),
                'body' => __('You earned: :reward. Show your card to redeem it.', ['reward' => $title], $locale),
                'messageType' => 'TEXT_AND_NOTIFY',
            ],
        ]);
    }
}
