<?php

namespace App\Http\Resources;

use App\Services\Loyalty\ScanResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property ScanResult $resource */
class ScanResultResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        $result = $this->resource;
        $rewardIssued = $result->action === 'stamp' && $result->reward !== null;

        return [
            'action' => $result->action,
            'replayed' => $result->replayed,
            'reward_issued' => $rewardIssued,
            'message' => match (true) {
                $result->action === 'redeem' => __('Reward redeemed'),
                $rewardIssued => __('Reward earned!'),
                default => __('Stamp added'),
            },
            ...CardSummaryResource::cardPayload($result->card->fresh() ?? $result->card),
        ];
    }
}
