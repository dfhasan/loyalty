<?php

namespace App\Http\Resources;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Customer */
class CustomerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'locale' => $this->locale,
            'marketing_consent' => (bool) $this->marketing_consent,
            'created_at' => $this->created_at?->toIso8601String(),
            'cards' => CardResource::collection($this->whenLoaded('cards')),
        ];
    }
}
