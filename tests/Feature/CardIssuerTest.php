<?php

namespace Tests\Feature;

use App\Enums\CardStatus;
use App\Models\Customer;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Services\Cards\CardIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CardIssuerTest extends TestCase
{
    use RefreshDatabase;

    private function issue(): LoyaltyCard
    {
        $program = LoyaltyProgram::factory()->create();
        $customer = Customer::factory()->for($program->business)->create();

        return app(CardIssuer::class)->issue($customer, $program);
    }

    public function test_issue_creates_active_card_with_identity(): void
    {
        $card = $this->issue();

        $this->assertSame(CardStatus::Active, $card->status);
        $this->assertSame(0, $card->stamps_count);
        $this->assertSame(0, $card->rewards_available);
        $this->assertTrue(\Illuminate\Support\Str::isUuid($card->serial));
        $this->assertMatchesRegularExpression('/^LC-[0-9A-Z]{6}$/', $card->display_code);
        $this->assertSame($card->program->business_id, $card->business_id);
    }

    public function test_issue_is_idempotent(): void
    {
        $program = LoyaltyProgram::factory()->create();
        $customer = Customer::factory()->for($program->business)->create();

        $first = app(CardIssuer::class)->issue($customer, $program);
        $second = app(CardIssuer::class)->issue($customer, $program);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, LoyaltyCard::count());
    }

    public function test_qr_token_round_trips_and_is_not_stored_raw(): void
    {
        $card = $this->issue();
        $raw = $card->qrToken();

        $this->assertTrue(LoyaltyCard::findByQrToken($raw)->is($card));
        $row = json_encode(DB::table('loyalty_cards')->first());
        $this->assertStringNotContainsString($raw, $row);
        $this->assertStringNotContainsString($card->publicToken(), $row);
    }

    public function test_public_and_qr_tokens_differ(): void
    {
        $card = $this->issue();

        $this->assertNotSame($card->qrToken(), $card->publicToken());
        $this->assertTrue(LoyaltyCard::findByPublicToken($card->publicToken())->is($card));
        $this->assertNull(LoyaltyCard::findByQrToken($card->publicToken()));
    }

    public function test_rotate_invalidates_old_token(): void
    {
        $card = $this->issue();
        $old = $card->qrToken();

        $new = $card->rotateQrToken();

        $this->assertNull(LoyaltyCard::findByQrToken($old));
        $this->assertTrue(LoyaltyCard::findByQrToken($new)->is($card));
        $this->assertSame($new, $card->fresh()->qrToken());
    }

    public function test_tokens_are_hidden_from_serialization(): void
    {
        $json = $this->issue()->toJson();

        foreach (['qr_token_hash', 'qr_token_encrypted', 'public_token_hash', 'public_token_encrypted'] as $field) {
            $this->assertStringNotContainsString($field, $json);
        }
    }

    public function test_trashed_card_not_found_by_token(): void
    {
        $card = $this->issue();
        $raw = $card->qrToken();
        $card->delete();

        $this->assertNull(LoyaltyCard::findByQrToken($raw));
    }

    public function test_program_is_running_window(): void
    {
        $this->travelTo('2026-12-04 12:00:00');

        $this->assertTrue(LoyaltyProgram::factory()->make(['starts_at' => null, 'ends_at' => null])->isRunning());
        $this->assertFalse(LoyaltyProgram::factory()->make(['starts_at' => '2026-12-05'])->isRunning(), 'before start');
        $this->assertTrue(LoyaltyProgram::factory()->make(['starts_at' => '2026-12-01', 'ends_at' => '2026-12-31'])->isRunning());
        $this->assertFalse(LoyaltyProgram::factory()->make(['ends_at' => '2026-12-04 11:59:59'])->isRunning(), 'after end');
        $this->assertFalse(LoyaltyProgram::factory()->make(['is_active' => false])->isRunning(), 'inactive');
    }
}
