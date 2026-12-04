<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Employee;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ScannerPageTest extends TestCase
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
        $this->card->customer->update(['name' => 'Sarah Khalid', 'phone' => '+96599991234']);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge(['qr_token' => $this->card->qrToken(), 'idempotency_key' => (string) Str::uuid()], $overrides);
    }

    public function test_scanner_page_requires_scan_ability(): void
    {
        $this->get('/scanner')->assertRedirect('/login');

        $noScan = Employee::factory()->for($this->staff->business)->staff()->create(['can_scan' => false]);
        $this->actingAs($noScan->user)->get('/scanner')->assertForbidden();

        $this->actingAs($this->staff->user)->get('/scanner')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Scanner/Index')
                ->where('canSearchCustomers', false)
                ->where('business.name', $this->staff->business->name));
    }

    public function test_web_stamp_endpoint_uses_session_auth_and_csrf(): void
    {
        foreach (['scanner.lookup', 'scanner.stamp', 'scanner.redeem'] as $name) {
            $middleware = Route::getRoutes()->getByName($name)->gatherMiddleware();
            $this->assertContains('web', $middleware, "$name must run with session + CSRF");
            $this->assertContains('can:scan', $middleware);
            $this->assertContains('throttle:scan', $middleware);
        }

        // A Sanctum token alone (no session) does not open the web endpoints.
        Sanctum::actingAs($this->staff->user);
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer nope')->postJson('/scanner/stamp', $this->payload())
            ->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');

        $this->actingAs($this->staff->user, 'web')->postJson('/scanner/stamp', $this->payload())
            ->assertOk()->assertJsonPath('card.stamps_count', 1)->assertJsonPath('customer.display_name', 'Sarah K.');
    }

    public function test_web_stamp_same_envelope_as_api(): void
    {
        $this->actingAs($this->staff->user)->postJson('/scanner/stamp', $this->payload())->assertOk();
        $web = $this->postJson('/scanner/stamp', $this->payload())->assertStatus(422);

        Sanctum::actingAs($this->staff->user);
        $api = $this->postJson('/api/v1/scan/stamp', $this->payload())->assertStatus(422);

        $this->assertSame('cooldown_active', $web->json('error.code'));
        $this->assertSame($api->json('error.code'), $web->json('error.code'));
        $this->assertSame(array_keys($api->json('error')), array_keys($web->json('error')));
        $this->assertSame($api->json('error.message'), $web->json('error.message'));
    }

    public function test_api_errors_follow_accept_language(): void
    {
        Sanctum::actingAs($this->staff->user);

        $message = $this->withHeader('Accept-Language', 'ar')
            ->postJson('/api/v1/scan/stamp', $this->payload(['qr_token' => 'nope']))
            ->assertNotFound()->json('error.message');

        $this->assertSame(__('errors.invalid_card', [], 'ar'), $message);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $message);
    }

    public function test_web_lookup_returns_card_summary_without_contact_details(): void
    {
        $response = $this->actingAs($this->staff->user)->postJson('/scanner/lookup', ['qr_token' => $this->card->qrToken()])
            ->assertOk()
            ->assertJsonPath('eligibility.can_stamp', true)
            ->assertJsonPath('card.display_code', $this->card->display_code);

        $this->assertStringNotContainsString('+96599991234', $response->getContent());
        $this->assertStringNotContainsString('Khalid', $response->getContent());
    }

    public function test_manager_can_search_customers_from_scanner(): void
    {
        $manager = Employee::factory()->for($this->staff->business)->manager()->create();

        $this->actingAs($manager->user)->get('/scanner')
            ->assertInertia(fn (Assert $p) => $p->where('canSearchCustomers', true));
    }
}
