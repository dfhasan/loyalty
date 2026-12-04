<?php

namespace App\Http\Resources;

use App\Models\LoyaltyTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One ledger row. The customer appears only as "Sarah K." — this list is open to staff
 * (their own rows), who never see contact details.
 *
 * @mixin LoyaltyTransaction
 */
class TransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $card = $this->card;

        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'quantity' => $this->quantity,
            'note' => $this->note,
            'created_at' => $this->created_at?->toIso8601String(),
            'card' => $card ? ['serial' => $card->serial, 'display_code' => $card->display_code, 'program' => ['id' => $card->program_id, 'name' => $card->program?->name]] : null,
            'customer' => $card?->customer ? ['id' => $card->customer->id, 'display_name' => $card->customer->displayName()] : null,
            'employee' => $this->employee ? ['id' => $this->employee->id, 'name' => $this->employee->user?->name ?? $this->employee->email] : null,
            'item' => $this->item ? ['id' => $this->item->id, 'name' => $this->item->name] : null,
        ];
    }
}
