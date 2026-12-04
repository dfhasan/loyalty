<?php

namespace App\Services\Cards;

use App\Enums\CardStatus;
use App\Enums\TransactionType;
use App\Events\RewardEarned;
use App\Jobs\SyncWalletPasses;
use App\Models\Employee;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyTransaction;
use App\Services\Audit\AuditLogger;
use App\Services\Loyalty\RewardIssuer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Owner/manager actions on one card. Each is audited and pushes the new state to wallets. */
class CardManager
{
    public function __construct(private AuditLogger $audit, private RewardIssuer $rewards) {}

    /**
     * Manual stamp correction (spec §9). Positive adds stamps and issues any rewards they complete;
     * negative removes stamps but never below zero and never takes back issued rewards.
     * Bypasses cooldown and daily cap on purpose: it is a correction, not a visit.
     */
    public function adjust(LoyaltyCard $card, ?Employee $employee, int $quantity, string $note): LoyaltyTransaction
    {
        [$transaction, $rewards, $locked] = DB::transaction(function () use ($card, $employee, $quantity, $note) {
            $locked = LoyaltyCard::withoutGlobalScope('business')->lockForUpdate()->findOrFail($card->id);
            $applied = max(-$locked->stamps_count, $quantity);

            if ($applied === 0) {
                throw ValidationException::withMessages(['quantity' => __('This card has no stamps to remove.')]);
            }

            $request = request();
            $transaction = LoyaltyTransaction::create([
                'business_id' => $locked->business_id,
                'card_id' => $locked->id,
                'employee_id' => $employee?->id,
                'type' => TransactionType::Adjustment,
                'quantity' => $applied,
                'note' => $note,
                'ip' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            ]);

            $before = $locked->stamps_count;
            $locked->stamps_count += $applied;
            $locked->lifetime_stamps = max(0, $locked->lifetime_stamps + $applied);
            $rewards = $this->rewards->issueDue($locked, $locked->program, $employee?->id, $transaction, now());
            $locked->save();

            $this->audit->log('card.adjusted', $locked, [
                'quantity' => $applied,
                'requested' => $quantity,
                'stamps' => ['from' => $before, 'to' => $locked->stamps_count],
                'rewards_issued' => count($rewards),
                'note' => $note,
            ]);
            foreach ($rewards as $reward) {
                $this->audit->log('reward.issued', $reward, ['card_id' => $locked->id, 'source' => 'adjustment']);
            }

            return [$transaction, $rewards, $locked];
        });

        $card->setRawAttributes($locked->getAttributes(), true);
        if ($rewards) {
            foreach ($rewards as $reward) {
                RewardEarned::dispatch($card, $reward);
            }
        } else {
            SyncWalletPasses::dispatch($card->id)->afterCommit();
        }

        return $transaction;
    }

    /** New QR secret; screenshots and old passes stop working immediately. The token is never logged. */
    public function rotateQr(LoyaltyCard $card): void
    {
        $card->rotateQrToken();
        $this->audit->log('card.qr_rotated', $card, ['serial' => $card->serial]);
        SyncWalletPasses::dispatch($card->id)->afterCommit();
    }

    public function setStatus(LoyaltyCard $card, CardStatus $status): void
    {
        $from = $card->status;
        if ($from === $status) {
            return;
        }

        $card->update(['status' => $status]);
        $this->audit->log('card.status_changed', $card, ['from' => $from->value, 'to' => $status->value]);
        SyncWalletPasses::dispatch($card->id)->afterCommit();
    }
}
