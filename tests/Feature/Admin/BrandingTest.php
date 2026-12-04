<?php

namespace Tests\Feature\Admin;

use App\Events\CardDesignChanged;
use App\Models\AuditLog;
use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BrandingTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Lumière Salon',
            'theme_preset' => 'plum',
            'background_color' => '#4C1D95',
            'foreground_color' => '#FFFFFF',
            'label_color' => '#DDD6FE',
            'stamp_icon' => 'scissors',
            'default_locale' => 'ar',
            'timezone' => 'Asia/Riyadh',
            'contact_email' => 'hello@lumiere.test',
            'contact_phone' => '+966 50 000 0000',
        ];
    }

    public function test_owner_sees_branding_page(): void
    {
        $owner = Employee::factory()->owner()->create();

        $this->actingAs($owner->user)->get('/settings/branding')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Branding')
                ->has('business.background_color')
                ->has('presets.noir')
                ->has('icons', 13)
                ->has('timezones'));
    }

    public function test_owner_updates_branding_and_low_contrast_is_rejected_with_suggestion(): void
    {
        $owner = Employee::factory()->owner()->create();

        $this->actingAs($owner->user)
            ->from('/settings/branding')
            ->post('/settings/branding', $this->payload(['foreground_color' => '#777777', 'background_color' => '#888888']))
            ->assertRedirect('/settings/branding')
            ->assertSessionHasErrors(['foreground_color', 'suggested_foreground']);

        $this->assertNotSame('#888888', $owner->business->fresh()->background_color);

        $this->actingAs($owner->user)->post('/settings/branding', $this->payload())->assertRedirect()->assertSessionHasNoErrors();

        $business = $owner->business->fresh();
        $this->assertSame('Lumière Salon', $business->name);
        $this->assertSame('#4C1D95', $business->background_color);
        $this->assertSame('scissors', $business->stamp_icon);
        $this->assertSame('ar', $business->default_locale);
        $this->assertTrue(AuditLog::where('action', 'branding.updated')->exists());
    }

    public function test_low_contrast_json_request_gets_422_with_suggestion(): void
    {
        $owner = Employee::factory()->owner()->create();

        $this->actingAs($owner->user)
            ->postJson('/settings/branding', $this->payload(['foreground_color' => '#777777', 'background_color' => '#888888']))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonStructure(['error' => ['fields' => ['foreground_color', 'suggested_foreground']]]);
    }

    public function test_manager_cannot_update_branding(): void
    {
        $manager = Employee::factory()->manager()->create();

        $this->actingAs($manager->user)->get('/settings/branding')->assertForbidden();
        $this->actingAs($manager->user)->post('/settings/branding', $this->payload())->assertForbidden();
    }

    public function test_svg_logo_rejected(): void
    {
        Storage::fake('public');
        $owner = Employee::factory()->owner()->create();
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $this->actingAs($owner->user)->post('/settings/branding', $this->payload(['logo' => $svg]))->assertSessionHasErrors('logo');
        $this->assertNull($owner->business->fresh()->logo_path);
    }

    public function test_logo_converted_to_png_within_bounds(): void
    {
        Storage::fake('public');
        $owner = Employee::factory()->owner()->create();

        $this->actingAs($owner->user)
            ->post('/settings/branding', $this->payload(['logo' => UploadedFile::fake()->image('logo.jpg', 2000, 2000), 'icon' => UploadedFile::fake()->image('icon.png', 500, 300)]))
            ->assertSessionHasNoErrors();

        $business = $owner->business->fresh();
        $this->assertSame("businesses/{$business->id}/logo.png", $business->logo_path);
        Storage::disk('public')->assertExists($business->logo_path);
        $bytes = Storage::disk('public')->get($business->logo_path);
        $this->assertStringStartsWith("\x89PNG", $bytes);
        [$w, $h] = getimagesizefromstring($bytes);
        $this->assertLessThanOrEqual(150, $h);
        $this->assertLessThanOrEqual(480, $w);

        [$iw, $ih] = getimagesizefromstring(Storage::disk('public')->get($business->icon_path));
        $this->assertLessThanOrEqual(87, max($iw, $ih));
    }

    public function test_logo_can_be_removed(): void
    {
        Storage::fake('public');
        $owner = Employee::factory()->owner()->create();
        $this->actingAs($owner->user)->post('/settings/branding', $this->payload(['logo' => UploadedFile::fake()->image('logo.png', 300, 100)]));
        $path = $owner->business->fresh()->logo_path;

        $this->actingAs($owner->user)->post('/settings/branding', $this->payload(['remove_logo' => true]))->assertSessionHasNoErrors();

        $this->assertNull($owner->business->fresh()->logo_path);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_branding_change_dispatches_card_design_changed(): void
    {
        Event::fake([CardDesignChanged::class]);
        $owner = Employee::factory()->owner()->create();

        $this->actingAs($owner->user)->post('/settings/branding', $this->payload());

        Event::assertDispatched(CardDesignChanged::class, fn ($e) => $e->businessId === $owner->business_id && $e->programId === null);
    }

    public function test_contact_only_change_does_not_resync_passes(): void
    {
        $owner = Employee::factory()->owner()->create();
        $this->actingAs($owner->user)->post('/settings/branding', $this->payload());
        Event::fake([CardDesignChanged::class]);

        $this->actingAs($owner->user)->post('/settings/branding', $this->payload(['timezone' => 'Europe/London']));

        Event::assertNotDispatched(CardDesignChanged::class);
    }
}
