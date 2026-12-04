<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\LoyaltyCard;
use App\Services\Wallet\Apple\AppleWalletPlatform;
use App\Services\Wallet\CardDesign;
use App\Services\Wallet\Google\GoogleWalletPlatform;
use App\Support\Cards\QrSvg;
use App\Support\Locale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The customer's own card at /c/{publicToken}. The token is the only credential, so the page shows
 * the card and nothing about the customer beyond their first name.
 */
class CardPageController extends Controller
{
    public function show(Request $request, string $publicToken, AppleWalletPlatform $apple, GoogleWalletPlatform $google): Response
    {
        $card = $this->card($publicToken);

        // The page speaks the customer's language unless the visitor picked one with the switcher.
        if (! $request->session()->has('locale')) {
            app()->setLocale($card->customer->preferredLocale() ?? Locale::DEFAULT);
        }
        $locale = app()->getLocale();

        $program = $card->program;
        $business = $card->business;
        $design = CardDesign::fromCard($card);
        $text = fn (string $field) => ($program->getTranslation($field, $locale, false) ?: $program->getTranslation($field, Locale::DEFAULT, false)) ?: null;
        $rewardTitle = $text('reward_title');

        return Inertia::render('Public/Card', [
            'card' => [
                ...$this->snapshot($card),
                'display_code' => $card->display_code,
                'first_name' => $this->firstName($card->customer->name),
                'program_name' => $text('name'),
                'reward_title' => $rewardTitle,
                'reward_description' => $text('reward_description'),
                'terms' => $text('terms'),
                'progress' => $this->progress($card, $rewardTitle),
                'strip_url' => route('img.strip', ['serial' => $card->serial, 'scale' => 2, 'v' => $design->hash()]),
                'qr_svg' => $card->isActive() ? QrSvg::make($card->qrToken()) : null,
                'state_url' => route('card.state', $publicToken),
            ],
            'design' => [
                'background' => $design->background,
                'foreground' => $design->foreground,
                'label' => $design->label,
                'logoUrl' => $business->logoUrl(),
                'businessName' => $business->name,
            ],
            'wallet' => [
                'apple_url' => $card->isActive() && $apple->isConfigured() ? route('wallet.apple.download', $publicToken) : null,
                'google_url' => $card->isActive() && $google->isConfigured() ? route('wallet.google.save', $publicToken) : null,
                'badges' => $this->badges($locale),
            ],
        ]);
    }

    /** Polled when the page regains focus: counts only, never cached. */
    public function state(string $publicToken): JsonResponse
    {
        return response()->json($this->snapshot($this->card($publicToken)))
            ->header('Cache-Control', 'no-store, private');
    }

    private function card(string $publicToken): LoyaltyCard
    {
        return LoyaltyCard::findByPublicToken($publicToken) ?? abort(404);
    }

    /** @return array{stamps_count: int, stamps_required: int, rewards_available: int, status: string, updated_at: ?string} */
    private function snapshot(LoyaltyCard $card): array
    {
        return [
            'stamps_count' => $card->stamps_count,
            'stamps_required' => (int) $card->program->stamps_required,
            'rewards_available' => $card->rewards_available,
            'status' => $card->status->value,
            'updated_at' => $card->updated_at?->toIso8601String(),
        ];
    }

    private function progress(LoyaltyCard $card, ?string $rewardTitle): string
    {
        if ($card->rewards_available > 0) {
            return trans_choice('Your reward is ready! Show this card to redeem it.|You have :count rewards ready! Show this card to redeem them.', $card->rewards_available);
        }

        $remaining = max(1, (int) $card->program->stamps_required - $card->stamps_count);

        return $rewardTitle
            ? trans_choice(':count more visit to your :reward|:count more visits to your :reward', $remaining, ['reward' => $rewardTitle])
            : trans_choice(':count more visit to your reward|:count more visits to your reward', $remaining);
    }

    private function firstName(string $name): string
    {
        return preg_split('/\s+/u', trim($name))[0] ?? '';
    }

    /** Official badge artwork when it has been downloaded into public/wallet-badges (see its README). */
    private function badges(string $locale): array
    {
        $badge = function (string $platform) use ($locale): ?string {
            foreach ([$locale, Locale::DEFAULT] as $lang) {
                if (is_file(public_path("wallet-badges/{$platform}-{$lang}.svg"))) {
                    return asset("wallet-badges/{$platform}-{$lang}.svg");
                }
            }

            return null;
        };

        return ['apple' => $badge('apple'), 'google' => $badge('google')];
    }
}
