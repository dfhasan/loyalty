<?php

namespace App\Services\Loyalty;

use App\Enums\RewardStatus;
use App\Enums\TransactionType;
use App\Events\RewardEarned;
use App\Events\StampAdded;
use App\Exceptions\Loyalty\CardNotEligibleException;
use App\Exceptions\Loyalty\CooldownActiveException;
use App\Exceptions\Loyalty\DailyLimitReachedException;
use App\Models\Employee;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyProgramItem;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyTransaction;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Adds one stamp (spec §6.1). Order matters:
 * resolve → idempotent replay → eligibility → [lock card → cooldown → daily cap → write → reward] → events.
 */
class StampService
{
    public function __construct(
        private CardResolver $resolver,
        private AuditLogger $audit,
    ) {}

    public function addStamp(Employee $employee, string $rawToken, string $idempotencyKey, ?int $programItemId = null): ScanResult
    {
        $card = $this->resolver->resolve($employee, $rawToken);

        if ($replay = $this->replay($employee->business_id, $idempotencyKey)) {
            return $replay;
        }

        $program = $card->program;
        $this->assertEligible($card, $program, $programItemId);

        try {
            return DB::transaction(fn () => $this->write($employee, $card->id, $program, $idempotencyKey, $programItemId));
        } catch (UniqueConstraintViolationException $e) {
            // Two concurrent requests with the same key: the other one committed first.
            return $this->replay($employee->business_id, $idempotencyKey) ?? throw $e;
        }
    }

    private function write(Employee $employee, int $cardId, LoyaltyProgram $program, string $key, ?int $itemId): ScanResult
    {
        $card = LoyaltyCard::withoutGlobalScope('business')->lockForUpdate()->findOrFail($cardId);
        $now = now();

        if ($program->stamp_cooldown_minutes > 0 && $card->last_stamped_at) {
            $readyAt = $card->last_stamped_at->copy()->addMinutes($program->stamp_cooldown_minutes);
            if ($readyAt->gt($now)) {
                throw CooldownActiveException::for((int) ceil($now->diffInSeconds($readyAt, true)));
            }
        }

        if ($program->max_stamps_per_day) {
            $tz = $card->business->timezone ?: config('app.timezone');
            $dayStart = $now->copy()->setTimezone($tz)->startOfDay()->utc();
            $stampsToday = LoyaltyTransaction::withoutGlobalScope('business')
                ->where('card_id', $card->id)
                ->where('type', TransactionType::Stamp)
                ->where('created_at', '>=', $dayStart)
                ->count();
            if ($stampsToday >= $program->max_stamps_per_day) {
                throw new DailyLimitReachedException;
            }
        }

        $request = $this->request();
        $transaction = LoyaltyTransaction::create([
            'business_id' => $card->business_id,
            'card_id' => $card->id,
            'employee_id' => $employee->id,
            'type' => TransactionType::Stamp,
            'quantity' => 1,
            'program_item_id' => $itemId,
            'idempotency_key' => $key,
            'ip' => $request?->ip(),
            'user_agent' => $request ? Str::limit((string) $request->userAgent(), 250, '') : null,
        ]);

        $card->stamps_count += 1;
        $card->lifetime_stamps += 1;
        $card->last_stamped_at = $now;

        $reward = null;
        if ($card->stamps_count >= $program->stamps_required) {
            $reward = LoyaltyReward::create([
                'business_id' => $card->business_id,
                'card_id' => $card->id,
                'program_id' => $program->id,
                'title' => $program->getTranslations('reward_title'),
                'status' => RewardStatus::Available,
                'issued_transaction_id' => $transaction->id,
                'expires_at' => $program->reward_validity_days ? $now->copy()->addDays($program->reward_validity_days) : null,
            ]);
            LoyaltyTransaction::create([
                'business_id' => $card->business_id,
                'card_id' => $card->id,
                'employee_id' => $employee->id,
                'type' => TransactionType::RewardIssued,
                'quantity' => 1,
            ]);
            $card->stamps_count -= $program->stamps_required;
            $card->rewards_available += 1;
        }

        $card->save();

        $this->audit->log('stamp.added', $card, [
            'stamps' => "{$card->stamps_count}/{$program->stamps_required}",
            'employee_id' => $employee->id,
            'program_item_id' => $itemId,
        ]);
        if ($reward) {
            $this->audit->log('reward.issued', $reward, ['card_id' => $card->id]);
        }

        StampAdded::dispatch($card, $transaction);
        if ($reward) {
            RewardEarned::dispatch($card, $reward);
        }

        return new ScanResult($card, 'stamp', false, $reward, $transaction);
    }

    /**
     * Read-only preview for the scanner: could a stamp be added right now?
     *
     * @return array{can_stamp: bool, reason: ?string, retry_after_seconds: ?int}
     */
    public function eligibility(LoyaltyCard $card): array
    {
        $program = $card->program;
        $no = fn (string $reason, ?int $retry = null) => ['can_stamp' => false, 'reason' => $reason, 'retry_after_seconds' => $retry];

        if (! $program || $program->trashed() || ! $program->isRunning()) {
            return $no('program_inactive');
        }
        if (! $card->isActive()) {
            return $no('card_inactive');
        }
        if ($program->stamp_cooldown_minutes > 0 && $card->last_stamped_at) {
            $readyAt = $card->last_stamped_at->copy()->addMinutes($program->stamp_cooldown_minutes);
            if ($readyAt->isFuture()) {
                return $no('cooldown_active', (int) ceil(now()->diffInSeconds($readyAt, true)));
            }
        }

        return ['can_stamp' => true, 'reason' => null, 'retry_after_seconds' => null];
    }

    private function assertEligible(LoyaltyCard $card, ?LoyaltyProgram $program, ?int $itemId): void
    {
        if (! $program || $program->trashed() || ! $program->isRunning()) {
            throw CardNotEligibleException::because('program_inactive');
        }

        if (! $card->isActive()) {
            throw CardNotEligibleException::because('card_inactive');
        }

        $activeItems = LoyaltyProgramItem::withoutGlobalScope('business')
            ->where('program_id', $program->id)
            ->where('is_active', true);

        if ($activeItems->exists() && ($itemId === null || ! (clone $activeItems)->whereKey($itemId)->exists())) {
            throw CardNotEligibleException::because('item_not_eligible');
        }
    }

    /** A previous request with the same key in this business: return its outcome, change nothing. */
    public function replay(int $businessId, string $key): ?ScanResult
    {
        $transaction = LoyaltyTransaction::withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('idempotency_key', $key)
            ->first();

        if (! $transaction) {
            return null;
        }

        $reward = $transaction->type === TransactionType::Stamp
            ? LoyaltyReward::withoutGlobalScope('business')->where('issued_transaction_id', $transaction->id)->first()
            : LoyaltyReward::withoutGlobalScope('business')->find(
                DB::table('reward_redemptions')->where('transaction_id', $transaction->id)->value('reward_id')
            );

        return new ScanResult(
            LoyaltyCard::withoutGlobalScope('business')->withTrashed()->findOrFail($transaction->card_id),
            $transaction->type === TransactionType::RewardRedeemed ? 'redeem' : 'stamp',
            true,
            $reward,
            $transaction,
        );
    }

    private function request(): ?\Illuminate\Http\Request
    {
        return app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();
    }
}
