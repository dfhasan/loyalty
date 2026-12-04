<?php

namespace Tests\Feature;

use App\Enums\CardStatus;
use App\Enums\RewardStatus;
use App\Enums\TransactionType;
use App\Events\RewardEarned;
use App\Events\StampAdded;
use App\Exceptions\Loyalty\CardNotEligibleException;
use App\Exceptions\Loyalty\CooldownActiveException;
use App\Exceptions\Loyalty\DailyLimitReachedException;
use App\Exceptions\Loyalty\InvalidCardException;
use App\Models\Business;
use App\Models\Employee;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyProgramItem;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyTransaction;
use App\Services\Loyalty\StampService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

class StampServiceTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Employee $staff;

    private LoyaltyProgram $program;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-04 10:00:00');

        $this->business = Business::factory()->create(['timezone' => 'UTC']);
        $this->staff = Employee::factory()->for($this->business)->staff()->create();
        $this->program = LoyaltyProgram::factory()->for($this->business)->create(['stamps_required' => 4]);
    }

    private function card(array $attrs = [], ?LoyaltyProgram $program = null): LoyaltyCard
    {
        return LoyaltyCard::factory()->for($program ?? $this->program, 'program')->create($attrs);
    }

    private function stamp(LoyaltyCard $card, ?string $key = null, ?int $itemId = null)
    {
        return app(StampService::class)->addStamp($this->staff, $card->qrToken(), $key ?? (string) Str::uuid(), $itemId);
    }

    public function test_adds_stamp_and_records_transaction(): void
    {
        Event::fake([StampAdded::class, RewardEarned::class]);
        $card = $this->card(['stamps_count' => 1, 'lifetime_stamps' => 1]);

        $result = $this->stamp($card);

        $card->refresh();
        $this->assertSame(2, $card->stamps_count);
        $this->assertSame(2, $card->lifetime_stamps);
        $this->assertEquals(now(), $card->last_stamped_at);
        $this->assertFalse($result->replayed);
        $this->assertSame('stamp', $result->action);
        $this->assertNull($result->reward);
        $this->assertSame(TransactionType::Stamp, $result->transaction->type);
        $this->assertSame($this->staff->id, $result->transaction->employee_id);
        $this->assertSame(1, LoyaltyTransaction::count());
        Event::assertDispatched(StampAdded::class, fn ($e) => $e->card->is($card));
        Event::assertNotDispatched(RewardEarned::class);
        $this->assertDatabaseHas('audit_logs', ['action' => 'stamp.added', 'subject_id' => $card->id]);
    }

    public function test_fourth_stamp_issues_reward_and_resets(): void
    {
        Event::fake([StampAdded::class, RewardEarned::class]);
        $card = $this->card(['stamps_count' => 3]);

        $result = $this->stamp($card);

        $card->refresh();
        $this->assertSame(0, $card->stamps_count);
        $this->assertSame(1, $card->rewards_available);
        $this->assertInstanceOf(LoyaltyReward::class, $result->reward);
        $this->assertSame(RewardStatus::Available, $result->reward->status);
        $this->assertSame('Free blow-dry', $result->reward->title);
        $this->assertSame($result->transaction->id, $result->reward->issued_transaction_id);
        $this->assertSame(1, LoyaltyTransaction::where('type', TransactionType::RewardIssued)->count());
        Event::assertDispatched(RewardEarned::class, fn ($e) => $e->reward->is($result->reward));
        $this->assertDatabaseHas('audit_logs', ['action' => 'reward.issued']);
    }

    public function test_reward_expiry_follows_validity_days(): void
    {
        $this->program->update(['reward_validity_days' => 30]);
        $card = $this->card(['stamps_count' => 3]);

        $result = $this->stamp($card);

        $this->assertEquals(now()->addDays(30), $result->reward->expires_at);
    }

    public function test_lowered_threshold_issues_on_next_stamp(): void
    {
        $card = $this->card(['stamps_count' => 5]);

        $result = $this->stamp($card);

        $this->assertNotNull($result->reward);
        $this->assertSame(2, $card->fresh()->stamps_count);
    }

    public function test_cooldown_blocks_second_scan(): void
    {
        $card = $this->card();
        $this->stamp($card);
        $this->travel(10)->minutes();

        try {
            $this->stamp($card);
            $this->fail('Expected cooldown');
        } catch (CooldownActiveException $e) {
            $this->assertSame('cooldown_active', $e->errorCode());
            $this->assertSame(422, $e->status());
            $this->assertSame(3000, $e->context()['retry_after_seconds']);
        }
        $this->assertSame(1, $card->fresh()->stamps_count);
    }

    public function test_zero_cooldown_allows_back_to_back(): void
    {
        $this->program->update(['stamp_cooldown_minutes' => 0]);
        $card = $this->card();

        $this->stamp($card);
        $this->stamp($card);

        $this->assertSame(2, $card->fresh()->stamps_count);
    }

    public function test_daily_cap_uses_business_timezone(): void
    {
        $this->business->update(['timezone' => 'Asia/Kuwait']); // UTC+3
        $this->program->update(['stamp_cooldown_minutes' => 0, 'max_stamps_per_day' => 1]);
        $card = $this->card();

        $this->travelTo('2026-12-04 20:30:00'); // 23:30 local, Dec 4
        $this->stamp($card);
        $this->travelTo('2026-12-04 21:30:00'); // 00:30 local, Dec 5
        $this->stamp($card);
        $this->travelTo('2026-12-04 21:45:00'); // 00:45 local, Dec 5 again

        $this->expectException(DailyLimitReachedException::class);
        $this->stamp($card);
    }

    public function test_replayed_key_returns_original_without_new_stamp(): void
    {
        $card = $this->card();
        $first = $this->stamp($card, 'key-1');

        $again = $this->stamp($card, 'key-1');

        $this->assertTrue($again->replayed);
        $this->assertSame($first->transaction->id, $again->transaction->id);
        $this->assertSame(1, $card->fresh()->stamps_count);
        $this->assertSame(1, LoyaltyTransaction::count());
    }

    public function test_replay_of_reward_stamp_returns_reward(): void
    {
        $card = $this->card(['stamps_count' => 3]);
        $first = $this->stamp($card, 'key-r');

        $again = $this->stamp($card, 'key-r');

        $this->assertTrue($again->replayed);
        $this->assertTrue($again->reward->is($first->reward));
    }

    public function test_other_business_card_is_invalid(): void
    {
        $otherProgram = LoyaltyProgram::factory()->create();
        $card = $this->card([], $otherProgram);

        $this->expectException(InvalidCardException::class);
        $this->stamp($card);
    }

    public function test_unknown_token_is_invalid(): void
    {
        $this->expectException(InvalidCardException::class);
        app(StampService::class)->addStamp($this->staff, 'not-a-real-token', (string) Str::uuid());
    }

    public function test_inactive_program_rejected(): void
    {
        $this->program->update(['is_active' => false]);

        $this->assertNotEligible('program_inactive', $this->card());
    }

    public function test_ended_program_rejected(): void
    {
        $this->program->update(['ends_at' => now()->subDay()]);

        $this->assertNotEligible('program_inactive', $this->card());
    }

    public function test_ineligible_item_rejected(): void
    {
        LoyaltyProgramItem::factory()->for($this->program, 'program')->create();
        $other = LoyaltyProgramItem::factory()->create(); // another program's item

        $this->assertNotEligible('item_not_eligible', $this->card(), $other->id);
    }

    public function test_item_required_when_program_has_items(): void
    {
        LoyaltyProgramItem::factory()->for($this->program, 'program')->create();

        $this->assertNotEligible('item_not_eligible', $this->card(), null);
    }

    public function test_eligible_item_is_recorded(): void
    {
        $item = LoyaltyProgramItem::factory()->for($this->program, 'program')->create();

        $result = $this->stamp($this->card(), null, $item->id);

        $this->assertSame($item->id, $result->transaction->program_item_id);
    }

    public function test_suspended_card_rejected(): void
    {
        $this->assertNotEligible('card_inactive', $this->card(['status' => CardStatus::Suspended]));
    }

    private function assertNotEligible(string $reason, LoyaltyCard $card, ?int $itemId = null): void
    {
        try {
            $this->stamp($card, null, $itemId);
            $this->fail("Expected card_not_eligible ({$reason})");
        } catch (CardNotEligibleException $e) {
            $this->assertSame('card_not_eligible', $e->errorCode());
            $this->assertSame($reason, $e->context()['reason']);
        }
        $this->assertSame(0, LoyaltyTransaction::count());
    }
}
