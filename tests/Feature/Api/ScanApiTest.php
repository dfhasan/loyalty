<?php

namespace Tests\Feature\Api;

use App\Enums\RewardStatus;
use App\Models\Business;
use App\Models\Employee;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyProgramItem;
use App\Models\LoyaltyReward;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ScanApiTest extends TestCase
{
    use RefreshDatabase;

    private Employee $staff;

    private LoyaltyCard $card;

    protected function setUp(): void
    {
        parent::setUp();
        $business = Business::factory()->create();
        $this->staff = Employee::factory()->for($business)->staff()->create();
        $program = LoyaltyProgram::factory()->for($business)->create(['stamps_required' => 4]);
        $this->card = LoyaltyCard::factory()->for($program, 'program')->create();
        $this->card->customer->update(['name' => 'Sarah Khalid', 'email' => 'sarah@private.test', 'phone' => '+96599991234']);
    }

    private function stamp(array $overrides = [])
    {
        return $this->postJson('/api/v1/scan/stamp', array_merge([
            'qr_token' => $this->card->qrToken(),
            'idempotency_key' => (string) Str::uuid(),
        ], $overrides));
    }

    public function test_staff_can_stamp_via_api(): void
    {
        Sanctum::actingAs($this->staff->user);

        $this->stamp()
            ->assertOk()
            ->assertJsonPath('action', 'stamp')
            ->assertJsonPath('replayed', false)
            ->assertJsonPath('customer.display_name', 'Sarah K.')
            ->assertJsonPath('card.stamps_count', 1)
            ->assertJsonPath('card.stamps_required', 4)
            ->assertJsonPath('card.display_code', $this->card->display_code)
            ->assertJsonPath('card.program.name', 'Loyalty Card')
            ->assertJsonPath('reward_issued', false);
    }

    public function test_reward_is_reported(): void
    {
        Sanctum::actingAs($this->staff->user);
        $this->card->update(['stamps_count' => 3]);

        $this->stamp()
            ->assertOk()
            ->assertJsonPath('reward_issued', true)
            ->assertJsonPath('card.rewards_available', 1)
            ->assertJsonCount(1, 'available_rewards')
            ->assertJsonPath('available_rewards.0.title', 'Free blow-dry');
    }

    public function test_response_never_contains_contact_or_token(): void
    {
        Sanctum::actingAs($this->staff->user);

        $body = $this->stamp()->assertOk()->getContent();

        $this->assertStringNotContainsString('sarah@private.test', $body);
        $this->assertStringNotContainsString('99991234', $body);
        $this->assertStringNotContainsString($this->card->qrToken(), $body);
        $this->assertStringNotContainsString($this->card->publicToken(), $body);
        $this->assertStringNotContainsString('"customer_id"', $body);
    }

    public function test_whitespace_wrapped_token_is_trimmed(): void
    {
        Sanctum::actingAs($this->staff->user);

        $this->stamp(['qr_token' => "  {$this->card->qrToken()}\n"])->assertOk();
    }

    public function test_overlong_or_url_token_rejected_without_query(): void
    {
        Sanctum::actingAs($this->staff->user);
        $this->staff->user->load('employee');
        DB::enableQueryLog();

        $this->stamp(['qr_token' => str_repeat('a', 200)])->assertStatus(404)->assertJsonPath('error.code', 'invalid_card');
        $this->stamp(['qr_token' => 'https://evil.example/x'])->assertStatus(404)->assertJsonPath('error.code', 'invalid_card');

        $cardQueries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from "loyalty_cards"'));
        $this->assertCount(0, $cardQueries);
    }

    public function test_error_envelope_has_translated_message(): void
    {
        Sanctum::actingAs($this->staff->user);

        $this->stamp(['qr_token' => 'nope'])
            ->assertStatus(404)
            ->assertExactJsonStructure(['error' => ['code', 'message']])
            ->assertJsonPath('error.message', __('errors.invalid_card'));
    }

    public function test_cooldown_maps_to_422_envelope(): void
    {
        // Timestamps persist at whole seconds; a microsecond clock would make this 3599 or 3600.
        $this->freezeSecond();
        Sanctum::actingAs($this->staff->user);
        $this->stamp()->assertOk();

        $this->stamp()
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'cooldown_active')
            ->assertJsonPath('error.retry_after_seconds', 3600);
    }

    public function test_replayed_key_returns_200_and_flag(): void
    {
        Sanctum::actingAs($this->staff->user);
        $key = (string) Str::uuid();
        $this->stamp(['idempotency_key' => $key])->assertOk();

        $this->stamp(['idempotency_key' => $key])->assertOk()->assertJsonPath('replayed', true)->assertJsonPath('card.stamps_count', 1);
    }

    public function test_idempotency_key_must_be_uuid(): void
    {
        Sanctum::actingAs($this->staff->user);

        $this->stamp(['idempotency_key' => 'x'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonStructure(['error' => ['fields' => ['idempotency_key']]]);
    }

    public function test_eleventh_failed_lookup_is_429(): void
    {
        Sanctum::actingAs($this->staff->user);

        for ($i = 0; $i < 10; $i++) {
            $this->stamp(['qr_token' => 'bogus'.$i])->assertStatus(404);
        }

        $this->stamp()->assertStatus(429)->assertJsonPath('error.code', 'too_many_failed_scans');
    }

    public function test_employee_without_can_scan_gets_403(): void
    {
        $this->staff->update(['can_scan' => false]);
        Sanctum::actingAs($this->staff->user);

        $this->stamp()->assertForbidden();
    }

    public function test_guest_gets_401_envelope(): void
    {
        $this->stamp()->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
    }

    public function test_lookup_has_no_side_effects(): void
    {
        Sanctum::actingAs($this->staff->user);
        $item = LoyaltyProgramItem::factory()->for($this->card->program, 'program')->create(['name' => ['en' => 'Haircut']]);

        $this->postJson('/api/v1/scan/lookup', ['qr_token' => $this->card->qrToken()])
            ->assertOk()
            ->assertJsonPath('customer.display_name', 'Sarah K.')
            ->assertJsonPath('card.stamps_count', 0)
            ->assertJsonPath('items.0.id', $item->id)
            ->assertJsonPath('items.0.name', 'Haircut')
            ->assertJsonPath('eligibility.can_stamp', true);

        $this->assertSame(0, $this->card->fresh()->stamps_count);
        $this->assertDatabaseCount('loyalty_transactions', 0);
    }

    public function test_lookup_reports_cooldown(): void
    {
        Sanctum::actingAs($this->staff->user);
        $this->stamp()->assertOk();

        $this->postJson('/api/v1/scan/lookup', ['qr_token' => $this->card->qrToken()])
            ->assertOk()
            ->assertJsonPath('eligibility.can_stamp', false)
            ->assertJsonPath('eligibility.reason', 'cooldown_active');
    }

    public function test_redeem_via_api(): void
    {
        Sanctum::actingAs($this->staff->user);
        $this->card->update(['rewards_available' => 1]);
        $reward = LoyaltyReward::create([
            'business_id' => $this->card->business_id, 'card_id' => $this->card->id, 'program_id' => $this->card->program_id,
            'title' => ['en' => 'Free blow-dry'], 'status' => RewardStatus::Available,
        ]);

        $this->postJson('/api/v1/scan/redeem', ['qr_token' => $this->card->qrToken(), 'idempotency_key' => (string) Str::uuid()])
            ->assertOk()
            ->assertJsonPath('action', 'redeem')
            ->assertJsonPath('card.rewards_available', 0)
            ->assertJsonCount(0, 'available_rewards');

        $this->assertSame(RewardStatus::Redeemed, $reward->fresh()->status);
    }

    public function test_redeem_without_reward_is_422(): void
    {
        Sanctum::actingAs($this->staff->user);

        $this->postJson('/api/v1/scan/redeem', ['qr_token' => $this->card->qrToken(), 'idempotency_key' => (string) Str::uuid()])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'no_reward_available');
    }

    public function test_token_issue_and_use(): void
    {
        $this->staff->user->update(['password' => bcrypt('secret-pass')]);

        $token = $this->postJson('/api/v1/auth/token', [
            'email' => $this->staff->user->email, 'password' => 'secret-pass', 'device_name' => 'Counter iPad',
        ])->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('user.email', $this->staff->user->email)
            ->assertJsonPath('employee.role', 'staff')
            ->assertJsonPath('business.id', $this->staff->business_id);
    }

    public function test_token_issue_rejects_bad_password(): void
    {
        $this->postJson('/api/v1/auth/token', [
            'email' => $this->staff->user->email, 'password' => 'wrong', 'device_name' => 'x',
        ])->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
    }

    public function test_token_issue_rejects_user_without_business(): void
    {
        $user = \App\Models\User::factory()->create(['password' => bcrypt('secret-pass')]);

        $this->postJson('/api/v1/auth/token', ['email' => $user->email, 'password' => 'secret-pass', 'device_name' => 'x'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'no_business');
    }
}
