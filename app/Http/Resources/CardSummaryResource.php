<?php

namespace App\Http\Resources;

use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgramItem;
use App\Models\LoyaltyReward;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What the scanner may see about a card: first name + initial, progress, rewards.
 * Never contact details, tokens or internal ids other than reward/item ids.
 *
 * @mixin LoyaltyCard
 */
class CardSummaryResource extends JsonResource
{
    public static $wrap = null;

    public function __construct(LoyaltyCard $card, private ?array $eligibility = null)
    {
        parent::__construct($card);
    }

    public function toArray(Request $request): array
    {
        return [
            ...self::cardPayload($this->resource),
            'items' => LoyaltyProgramItem::withoutGlobalScope('business')
                ->where('program_id', $this->program_id)->where('is_active', true)->orderBy('id')->get()
                ->map(fn ($item) => ['id' => $item->id, 'name' => $item->name])->values(),
            'eligibility' => $this->eligibility,
        ];
    }

    /** Shared by lookup and stamp/redeem results. */
    public static function cardPayload(LoyaltyCard $card): array
    {
        $program = $card->program;

        return [
            'customer' => ['display_name' => $card->customer->displayName()],
            'card' => [
                'display_code' => $card->display_code,
                'status' => $card->status->value,
                'stamps_count' => $card->stamps_count,
                'stamps_required' => $program->stamps_required,
                'rewards_available' => $card->rewards_available,
                'program' => ['name' => $program->name],
            ],
            'available_rewards' => LoyaltyReward::withoutGlobalScope('business')
                ->where('card_id', $card->id)->redeemable()->orderBy('created_at')->orderBy('id')->get()
                ->map(fn ($r) => ['id' => $r->id, 'title' => $r->title, 'expires_at' => $r->expires_at?->toIso8601String()])
                ->values(),
        ];
    }
}
