<?php

namespace Tests\Feature;

use App\Enums\RewardStatus;
use App\Enums\TransactionType;
use App\Events\RewardRedeemed;
use App\Exceptions\Loyalty\InvalidCardException;
use App\Exceptions\Loyalty\NoRewardAvailableException;
use App\Models\Business;
use App\Models\Employee;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyTransaction;
use App\Models\RewardRedemption;
use App\Services\Loyalty\RedemptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

class RedemptionServiceTest extends TestCase
{
    use RefreshDatabase;

    private Employee $staff;

    private LoyaltyCard $card;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-04 10:00:00');

        $business = Business::factory()->create();
        $this->staff = Employee::factory()->for($business)->staff()->create();
        $program = LoyaltyProgram::factory()->for($business)->create();
        $this->card = LoyaltyCard::factory()->for($program, 'program')->create();
    }

    private function reward(array $attrs = []): LoyaltyReward
    {
        $this->card->increment('rewards_available');

        return LoyaltyReward::create(array_merge([
            'business_id' => $this->card->business_id,
            'card_id' => $this->card->id,
            'program_id' => $this->card->program_id,
            'title' => ['en' => 'Free blow-dry'],
            'status' => RewardStatus::Available,
        ], $attrs));
    }

    private function redeem(?string $key = null, ?int $rewardId = null)
    {
        return app(RedemptionService::class)->redeem($this->staff, $this->card->qrToken(), $key ?? (string) Str::uuid(), $rewardId);
    }

    public function test_redeems_oldest_available_reward(): void
    {
        Event::fake([RewardRedeemed::class]);
        $oldest = $this->reward(['created_at' => now()->subDays(3)]);
        $this->reward(['created_at' => now()->subDay()]);

        $result = $this->redeem();

        $this->assertSame('redeem', $result->action);
        $this->assertTrue($result->reward->is($oldest));
        $this->assertSame(RewardStatus::Redeemed, $oldest->fresh()->status);
        $this->assertEquals(now(), $oldest->fresh()->redeemed_at);
        $this->assertSame(1, $this->card->fresh()->rewards_available);
        $this->assertSame(TransactionType::RewardRedeemed, $result->transaction->type);
        $this->assertSame(-1, $result->transaction->quantity);
        $this->assertDatabaseHas('reward_redemptions', [
            'reward_id' => $oldest->id, 'employee_id' => $this->staff->id, 'transaction_id' => $result->transaction->id,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'reward.redeemed', 'subject_id' => $oldest->id]);
        Event::assertDispatched(RewardRedeemed::class, fn ($e) => $e->reward->is($oldest));
    }

    public function test_redeems_specific_reward(): void
    {
        $this->reward(['created_at' => now()->subDays(3)]);
        $chosen = $this->reward();

        $result = $this->redeem(null, $chosen->id);

        $this->assertTrue($result->reward->is($chosen));
    }

    public function test_no_reward_throws(): void
    {
        $this->expectException(NoRewardAvailableException::class);
        $this->redeem();
    }

    public function test_expired_reward_not_redeemable(): void
    {
        $this->reward(['expires_at' => now()->subMinute()]);

        $this->expectException(NoRewardAvailableException::class);
        $this->redeem();
    }

    public function test_other_cards_reward_cannot_be_redeemed(): void
    {
        $otherCard = LoyaltyCard::factory()->for($this->card->program, 'program')->create();
        $foreign = LoyaltyReward::create([
            'business_id' => $otherCard->business_id, 'card_id' => $otherCard->id, 'program_id' => $otherCard->program_id,
            'title' => ['en' => 'X'], 'status' => RewardStatus::Available,
        ]);

        $this->expectException(NoRewardAvailableException::class);
        $this->redeem(null, $foreign->id);
    }

    public function test_double_redeem_same_key_replays(): void
    {
        $this->reward();
        $this->reward();

        $first = $this->redeem('redeem-key');
        $again = $this->redeem('redeem-key');

        $this->assertTrue($again->replayed);
        $this->assertSame('redeem', $again->action);
        $this->assertTrue($again->reward->is($first->reward));
        $this->assertSame(1, RewardRedemption::count());
        $this->assertSame(1, $this->card->fresh()->rewards_available);
    }

    public function test_foreign_employee_cannot_redeem(): void
    {
        $this->reward();
        $outsider = Employee::factory()->staff()->create();

        $this->expectException(InvalidCardException::class);
        app(RedemptionService::class)->redeem($outsider, $this->card->qrToken(), (string) Str::uuid());
    }

    public function test_expire_command_updates_counts(): void
    {
        $this->reward(['expires_at' => now()->subDay()]);
        $this->reward(['expires_at' => now()->addDay()]);

        $this->artisan('loyalty:expire-rewards')->assertSuccessful();

        $this->assertSame(1, $this->card->fresh()->rewards_available);
        $this->assertSame(1, LoyaltyReward::where('status', RewardStatus::Expired)->count());
        $this->assertSame(1, LoyaltyReward::where('status', RewardStatus::Available)->count());
    }

    public function test_expire_command_is_idempotent(): void
    {
        $this->reward(['expires_at' => now()->subDay()]);

        $this->artisan('loyalty:expire-rewards');
        $this->artisan('loyalty:expire-rewards');

        $this->assertSame(0, $this->card->fresh()->rewards_available);
    }

    public function test_ledger_rows_cannot_be_edited(): void
    {
        $this->reward();
        $result = $this->redeem();

        $this->expectException(\LogicException::class);
        LoyaltyTransaction::find($result->transaction->id)->update(['quantity' => 5]);
    }
}
