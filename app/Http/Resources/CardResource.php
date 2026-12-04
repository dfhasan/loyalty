<?php

namespace App\Http\Resources;

use App\Models\LoyaltyCard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A card's state for staff tools. Deliberately carries no QR or public token, nor their hashes:
 * those only ever reach the customer (pass, card page).
 *
 * @mixin LoyaltyCard
 */
class CardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'serial' => $this->serial,
            'display_code' => $this->display_code,
            'status' => $this->status->value,
            'stamps_count' => $this->stamps_count,
            'stamps_required' => $this->program?->stamps_required,
            'rewards_available' => $this->rewards_available,
            'lifetime_stamps' => $this->lifetime_stamps,
            'last_stamped_at' => $this->last_stamped_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'program' => $this->program ? ['id' => $this->program->id, 'name' => $this->program->name] : null,
            'customer' => $this->whenLoaded('customer', fn () => ['id' => $this->customer->id, 'name' => $this->customer->name]),
        ];
    }
}
