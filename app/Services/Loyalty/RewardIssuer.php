<?php

namespace App\Services\Loyalty;

use App\Enums\RewardStatus;
use App\Enums\TransactionType;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyTransaction;
use Carbon\CarbonInterface;

/**
 * The reward rule (spec §5), shared by stamping and manual adjustments: while the card holds at
 * least `stamps_required` stamps, issue a reward and carry the remainder over. Call inside the
 * caller's transaction with the card row locked; the caller saves the card.
 */
class RewardIssuer
{
    /**
     * A stamp issues at most one reward ($limit 1), so a lowered target pays out one reward per
     * visit as spec §5 describes; an adjustment issues every reward it completes.
     *
     * @return list<LoyaltyReward>
     */
    public function issueDue(LoyaltyCard $card, LoyaltyProgram $program, ?int $employeeId, LoyaltyTransaction $source, CarbonInterface $now, int $limit = PHP_INT_MAX): array
    {
        $rewards = [];

        while ($card->stamps_count >= $program->stamps_required && count($rewards) < $limit) {
            $rewards[] = LoyaltyReward::create([
                'business_id' => $card->business_id,
                'card_id' => $card->id,
                'program_id' => $program->id,
                'title' => $program->getTranslations('reward_title'),
                'status' => RewardStatus::Available,
                'issued_transaction_id' => $source->id,
                'expires_at' => $program->reward_validity_days ? $now->copy()->addDays($program->reward_validity_days) : null,
            ]);
            LoyaltyTransaction::create([
                'business_id' => $card->business_id,
                'card_id' => $card->id,
                'employee_id' => $employeeId,
                'type' => TransactionType::RewardIssued,
                'quantity' => 1,
            ]);
            $card->stamps_count -= $program->stamps_required;
            $card->rewards_available += 1;
        }

        return $rewards;
    }
}
