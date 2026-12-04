<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_arabic_user_gets_rtl_document(): void
    {
        $user = User::factory()->create(['locale' => 'ar']);

        $this->actingAs($user)->get('/profile')
            ->assertOk()
            ->assertSee('<html lang="ar" dir="rtl"', false);
    }

    public function test_english_default_is_ltr(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('<html lang="en" dir="ltr"', false);
    }

    public function test_accept_language_ar_for_guest(): void
    {
        $this->withHeader('Accept-Language', 'ar-KW,ar;q=0.9')
            ->get('/login')
            ->assertSee('dir="rtl"', false);
    }

    public function test_locale_is_shared_with_inertia(): void
    {
        $user = User::factory()->create(['locale' => 'ar']);

        $this->actingAs($user)->get('/profile')
            ->assertInertia(fn ($page) => $page->where('locale', 'ar')->where('dir', 'rtl'));
    }

    public function test_locale_switch_persists_for_user(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/locale', ['locale' => 'ar'])->assertRedirect();

        $this->assertSame('ar', $user->fresh()->locale);
    }

    public function test_locale_switch_for_guest_uses_session(): void
    {
        $this->post('/locale', ['locale' => 'ar'])->assertRedirect();

        $this->get('/login')->assertSee('dir="rtl"', false);
    }

    public function test_unsupported_locale_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/locale', ['locale' => 'fr'])->assertStatus(422);
    }
}
