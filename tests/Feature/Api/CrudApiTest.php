<?php

namespace Tests\Feature\Api;

use App\Jobs\SyncWalletPasses;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CrudApiTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Employee $manager;

    private LoyaltyProgram $program;

    protected function setUp(): void
    {
        parent::setUp();
        $this->business = Business::factory()->create();
        $this->manager = Employee::factory()->for($this->business)->manager()->create();
        $this->program = LoyaltyProgram::factory()->for($this->business)->create();
    }

    public function test_api_customer_create_issues_card_when_program_given(): void
    {
        Sanctum::actingAs($this->manager->user);

        $response = $this->postJson('/api/v1/customers', [
            'name' => 'Noura Ali',
            'phone' => '+965 9999 1234',
            'program_id' => $this->program->id,
        ])->assertCreated();

        $response->assertJsonPath('data.name', 'Noura Ali')
            ->assertJsonPath('data.phone', '+96599991234')
            ->assertJsonCount(1, 'data.cards')
            ->assertJsonPath('data.cards.0.program.id', $this->program->id)
            ->assertJsonPath('data.cards.0.stamps_count', 0);

        // Same phone in another format: the existing customer, not a duplicate.
        $this->postJson('/api/v1/customers', ['name' => 'N. Ali', 'phone' => '0096599991234'])->assertOk();
        $this->assertSame(1, Customer::count());
    }

    public function test_api_customer_create_without_program_has_no_cards(): void
    {
        Sanctum::actingAs($this->manager->user);
        $this->postJson('/api/v1/customers', ['name' => 'Omar', 'email' => 'omar@example.test'])
            ->assertCreated()->assertJsonCount(0, 'data.cards');
    }

    public function test_api_validation_uses_envelope(): void
    {
        Sanctum::actingAs($this->manager->user);
        $this->postJson('/api/v1/customers', ['name' => ''])
            ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
    }

    public function test_api_resources_hide_tokens(): void
    {
        Sanctum::actingAs($this->manager->user);
        $card = LoyaltyCard::factory()->for($this->program, 'program')->create();
        LoyaltyTransaction::create(['business_id' => $this->business->id, 'card_id' => $card->id, 'employee_id' => $this->manager->id, 'type' => 'stamp', 'quantity' => 1, 'idempotency_key' => 'k-1']);

        $payloads = [
            $this->getJson('/api/v1/customers')->assertOk()->json(),
            $this->getJson("/api/v1/customers/{$card->customer_id}")->assertOk()->json(),
            $this->getJson("/api/v1/cards/{$card->serial}")->assertOk()->json(),
            $this->getJson('/api/v1/transactions')->assertOk()->json(),
            $this->getJson('/api/v1/programs')->assertOk()->json(),
        ];

        $secrets = [$card->qrToken(), $card->publicToken(), $card->qr_token_hash, $card->public_token_hash];
        foreach ($payloads as $payload) {
            $this->assertSame([], $this->forbiddenKeys($payload));
            foreach ($secrets as $secret) {
                $this->assertStringNotContainsString($secret, json_encode($payload));
            }
        }
    }

    public function test_rotate_qr_via_api(): void
    {
        Queue::fake();
        Sanctum::actingAs($this->manager->user);
        $card = LoyaltyCard::factory()->for($this->program, 'program')->create();
        $old = $card->qrToken();

        $this->postJson("/api/v1/cards/{$card->serial}/rotate-qr")->assertOk()->assertJsonMissingPath('data.qr_token');

        $this->assertNotSame($old, $card->fresh()->qrToken());
        Queue::assertPushed(SyncWalletPasses::class);
    }

    public function test_foreign_card_is_404_via_api(): void
    {
        Sanctum::actingAs($this->manager->user);
        $foreign = LoyaltyCard::factory()->create();
        $this->getJson("/api/v1/cards/{$foreign->serial}")->assertNotFound()->assertJsonPath('error.code', 'not_found');
    }

    public function test_staff_cannot_use_crud_api(): void
    {
        $staff = Employee::factory()->for($this->business)->staff()->create();
        Sanctum::actingAs($staff->user);
        $this->getJson('/api/v1/customers')->assertForbidden();
        $this->getJson('/api/v1/programs')->assertForbidden();
        // Staff may list transactions, but only their own.
        $this->getJson('/api/v1/transactions')->assertOk();
    }

    public function test_program_and_item_crud_via_api(): void
    {
        Sanctum::actingAs($this->manager->user);

        $id = $this->postJson('/api/v1/programs', [
            'name' => ['en' => 'Coffee club'],
            'reward_title' => ['en' => 'Free coffee'],
            'stamps_required' => 6,
            'stamp_cooldown_minutes' => 30,
            'is_active' => true,
            'use_business_colors' => true,
        ])->assertCreated()->assertJsonPath('data.stamps_required', 6)->json('data.id');

        $this->putJson("/api/v1/programs/{$id}", ['name' => ['en' => 'Coffee club+'], 'reward_title' => ['en' => 'Free coffee'], 'stamps_required' => 5, 'stamp_cooldown_minutes' => 30, 'is_active' => true, 'use_business_colors' => true])
            ->assertOk()->assertJsonPath('data.name.en', 'Coffee club+');

        $itemId = $this->postJson("/api/v1/programs/{$id}/items", ['name' => ['en' => 'Latte']])->assertCreated()->json('data.id');
        $this->getJson("/api/v1/programs/{$id}/items")->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson("/api/v1/programs/{$id}/items/{$itemId}")->assertNoContent();
        $this->deleteJson("/api/v1/programs/{$id}")->assertNoContent();
        $this->assertSoftDeleted('loyalty_programs', ['id' => $id]);
    }

    /** Every key path whose name is a token or a hash, anywhere in the payload. */
    private function forbiddenKeys(array $data, string $path = ''): array
    {
        $found = [];
        foreach ($data as $key => $value) {
            $here = $path === '' ? (string) $key : "{$path}.{$key}";
            if (is_string($key) && preg_match('/^(qr_token|public_token)|_hash$|token/i', $key)) {
                $found[] = $here;
            }
            if (is_array($value)) {
                $found = [...$found, ...$this->forbiddenKeys($value, $here)];
            }
        }

        return $found;
    }
}
