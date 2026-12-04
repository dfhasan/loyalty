<?php

namespace Tests\Feature\Public;

use App\Models\Business;
use App\Models\Customer;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Notifications\CardLinkNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EnrollmentTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private LoyaltyProgram $program;

    protected function setUp(): void
    {
        parent::setUp();
        $this->business = Business::factory()->create(['slug' => 'salon-noor', 'name' => 'Salon Noor']);
        $this->program = LoyaltyProgram::factory()->for($this->business)->create(['stamps_required' => 6]);
    }

    private function url(): string
    {
        return "/join/salon-noor/{$this->program->id}";
    }

    private function enroll(array $overrides = [])
    {
        return $this->post($this->url(), array_merge([
            'name' => 'Layla Hassan',
            'phone' => '+965 9999 1234',
            'email' => '',
            'locale' => 'ar',
            'website' => '',
        ], $overrides));
    }

    public function test_join_page_renders_program(): void
    {
        $this->get($this->url())->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertInertia(fn (Assert $p) => $p->component('Public/Join')
                ->where('available', true)
                ->where('business.name', 'Salon Noor')
                ->where('program.stamps_required', 6));
    }

    public function test_enroll_creates_customer_and_card_and_redirects(): void
    {
        $response = $this->enroll();

        $card = LoyaltyCard::withoutGlobalScopes()->sole();
        $response->assertRedirect('/c/'.$card->publicToken());
        $customer = Customer::withoutGlobalScopes()->sole();
        $this->assertSame('+96599991234', $customer->phone);
        $this->assertSame('ar', $customer->locale);
        $this->assertSame($this->business->id, $customer->business_id);
        $this->assertSame($this->program->id, $card->program_id);
    }

    public function test_enroll_same_phone_other_format_reuses_card(): void
    {
        Notification::fake();
        $this->enroll(['email' => 'layla@example.test']);

        // Someone typing the same number must not be shown that customer's card.
        $response = $this->enroll(['name' => 'Somebody', 'phone' => '0096599991234']);

        $this->assertSame(1, Customer::withoutGlobalScopes()->count());
        $this->assertSame(1, LoyaltyCard::withoutGlobalScopes()->count());
        $response->assertRedirect(route('join.existing', ['business' => 'salon-noor', 'program' => $this->program->id]));
        $this->assertStringNotContainsString('/c/', (string) $response->headers->get('Location'));
        Notification::assertSentTo(Customer::withoutGlobalScopes()->sole(), CardLinkNotification::class);
    }

    public function test_stranger_cannot_attach_email_to_existing_customer(): void
    {
        Notification::fake();
        $this->enroll(); // phone only

        $this->enroll(['phone' => '+96599991234', 'email' => 'attacker@example.test']);

        $this->assertNull(Customer::withoutGlobalScopes()->sole()->email);
        Notification::assertNothingSent();
    }

    public function test_honeypot_creates_nothing(): void
    {
        $this->enroll(['website' => 'https://spam.example'])->assertRedirect(route('join.thanks'));

        $this->assertSame(0, Customer::withoutGlobalScopes()->count());
        $this->assertSame(0, LoyaltyCard::withoutGlobalScopes()->count());
    }

    public function test_phone_or_email_required(): void
    {
        $this->enroll(['phone' => '', 'email' => ''])->assertSessionHasErrors('phone');
        $this->assertSame(0, Customer::withoutGlobalScopes()->count());
    }

    public function test_sixth_enroll_per_minute_throttled(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->enroll(['phone' => "+96550000{$i}00"])->assertRedirect();
        }
        $this->enroll(['phone' => '+96550000600'])->assertStatus(429);
        $this->assertSame(5, Customer::withoutGlobalScopes()->count());
    }

    public function test_inactive_program_shows_unavailable(): void
    {
        $this->program->update(['is_active' => false]);

        $this->get($this->url())->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Public/Join')->where('available', false));
        $this->enroll()->assertStatus(410);
        $this->assertSame(0, Customer::withoutGlobalScopes()->count());
    }

    public function test_program_of_another_business_is_404(): void
    {
        $other = LoyaltyProgram::factory()->create();
        $this->get("/join/salon-noor/{$other->id}")->assertNotFound();
    }
}
