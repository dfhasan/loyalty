<?php

namespace App\Http\Resources;

use App\Models\LoyaltyProgramItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin LoyaltyProgramItem */
class ProgramItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'program_id' => $this->program_id,
            'name' => (object) $this->getTranslations('name'),
            'is_active' => (bool) $this->is_active,
        ];
    }
}
