<?php

namespace Tests\Feature;

use App\Enums\BusinessRole;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusinessRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'business_name' => 'Lumière Salon',
            'default_locale' => 'ar',
            'timezone' => 'Asia/Kuwait',
            'name' => 'Sara Owner',
            'email' => 'owner@lumiere.test',
            'password' => 'password',
            'password_confirmation' => 'password',
        ], $overrides);
    }

    public function test_registration_creates_business_and_owner(): void
    {
        $this->post('/register', $this->payload())->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'owner@lumiere.test')->firstOrFail();
        $business = Business::firstOrFail();

        $this->assertAuthenticatedAs($user);
        $this->assertSame('lumiere-salon', $business->slug);
        $this->assertSame('ar', $business->default_locale);
        $this->assertSame('Asia/Kuwait', $business->timezone);
        $this->assertSame('noir', $business->theme_preset);
        $this->assertSame(BusinessRole::Owner, $user->employee->role);
        $this->assertTrue($user->employee->can_scan);
        $this->assertSame($business->id, $user->currentBusinessId());
    }

    public function test_slug_is_unique(): void
    {
        Business::factory()->create(['slug' => 'lumiere-salon']);

        $this->post('/register', $this->payload());

        $this->assertDatabaseHas('businesses', ['slug' => 'lumiere-salon-2']);
    }

    public function test_arabic_only_name_gets_a_slug(): void
    {
        $this->post('/register', $this->payload(['business_name' => 'صالون لوميير']));

        $slug = Business::firstOrFail()->slug;
        $this->assertMatchesRegularExpression('/^[a-z0-9-]{3,}$/', $slug);
    }

    public function test_business_name_and_locale_are_required(): void
    {
        $this->post('/register', $this->payload(['business_name' => '', 'default_locale' => 'fr']))
            ->assertSessionHasErrors(['business_name', 'default_locale']);

        $this->assertGuest();
    }

    public function test_invalid_timezone_falls_back_to_default(): void
    {
        $this->post('/register', $this->payload(['timezone' => 'Mars/Olympus']));

        $this->assertSame(config('app.timezone'), Business::firstOrFail()->timezone);
    }

    public function test_business_locale_applies_when_user_has_none(): void
    {
        $this->post('/register', $this->payload(['default_locale' => 'ar']));

        $this->get('/profile')->assertSee('dir="rtl"', false);
    }
}
