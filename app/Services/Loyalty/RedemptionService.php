<?php

namespace App\Services\Loyalty;

use App\Enums\RewardStatus;
use App\Enums\TransactionType;
use App\Events\RewardRedeemed;
use App\Exceptions\Loyalty\NoRewardAvailableException;
use App\Models\Employee;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyTransaction;
use App\Models\RewardRedemption;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Redeems one available reward on a card (spec §6.2). */
class RedemptionService
{
    public function __construct(
        private CardResolver $resolver,
        private AuditLogger $audit,
        private StampService $stamps,
    ) {}

    public function redeem(Employee $employee, string $rawToken, string $idempotencyKey, ?int $rewardId = null): ScanResult
    {
        $card = $this->resolver->resolve($employee, $rawToken);

        if ($replay = $this->stamps->replay($employee->business_id, $idempotencyKey)) {
            return $replay;
        }

        try {
            return DB::transaction(fn () => $this->write($employee, $card, $idempotencyKey, $rewardId));
        } catch (UniqueConstraintViolationException $e) {
            return $this->stamps->replay($employee->business_id, $idempotencyKey) ?? throw $e;
        }
    }

    private function write(Employee $employee, LoyaltyCard $card, string $key, ?int $rewardId): ScanResult
    {
        $card = LoyaltyCard::withoutGlobalScope('business')->lockForUpdate()->findOrFail($card->id);

        $reward = LoyaltyReward::withoutGlobalScope('business')
            ->where('card_id', $card->id)
            ->redeemable()
            ->when($rewardId, fn ($q) => $q->whereKey($rewardId))
            ->orderBy('created_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        if (! $reward) {
            throw new NoRewardAvailableException;
        }

        $now = now();
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        $transaction = LoyaltyTransaction::create([
            'business_id' => $card->business_id,
            'card_id' => $card->id,
            'employee_id' => $employee->id,
            'type' => TransactionType::RewardRedeemed,
            'quantity' => -1,
            'idempotency_key' => $key,
            'ip' => $request?->ip(),
            'user_agent' => $request ? Str::limit((string) $request->userAgent(), 250, '') : null,
        ]);

        $reward->forceFill(['status' => RewardStatus::Redeemed, 'redeemed_at' => $now])->save();

        RewardRedemption::create([
            'business_id' => $card->business_id,
            'reward_id' => $reward->id,
            'card_id' => $card->id,
            'employee_id' => $employee->id,
            'transaction_id' => $transaction->id,
            'redeemed_at' => $now,
        ]);

        $card->rewards_available = max(0, $card->rewards_available - 1);
        $card->save();

        $this->audit->log('reward.redeemed', $reward, ['card_id' => $card->id, 'employee_id' => $employee->id]);

        RewardRedeemed::dispatch($card, $reward);

        return new ScanResult($card, 'redeem', false, $reward, $transaction);
    }
}
