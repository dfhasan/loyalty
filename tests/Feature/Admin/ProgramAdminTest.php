<?php

namespace Tests\Feature\Admin;

use App\Events\CardDesignChanged;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyProgramItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProgramAdminTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_replace_recursive([
            'name' => ['en' => 'Blow-dry club', 'ar' => 'نادي التصفيف'],
            'description' => ['en' => 'Collect stamps on every visit', 'ar' => null],
            'reward_title' => ['en' => 'Free blow-dry', 'ar' => 'تصفيف مجاني'],
            'reward_description' => ['en' => null, 'ar' => null],
            'terms' => ['en' => 'One stamp per visit.', 'ar' => null],
            'stamps_required' => 8,
            'stamp_cooldown_minutes' => 60,
            'max_stamps_per_day' => null,
            'reward_validity_days' => 30,
            'starts_at' => null,
            'ends_at' => null,
            'is_active' => true,
            'use_business_colors' => true,
            'background_color' => null,
            'foreground_color' => null,
            'label_color' => null,
            'stamp_icon' => null,
        ], $overrides);
    }

    public function test_program_crud_with_arabic_translation(): void
    {
        $owner = Employee::factory()->owner()->create();

        $this->actingAs($owner->user)->get('/programs')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Programs/Index'));
        $this->actingAs($owner->user)->get('/programs/create')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Programs/Form')->where('program', null));

        $this->actingAs($owner->user)->post('/programs', $this->payload())->assertRedirect();
        $program = LoyaltyProgram::sole();
        $this->assertSame($owner->business_id, $program->business_id);
        $this->assertSame('نادي التصفيف', $program->getTranslation('name', 'ar'));
        $this->assertSame('Blow-dry club', $program->getTranslation('name', 'en'));
        $this->assertSame(8, $program->stamps_required);
        $this->assertNull($program->background_color);

        $this->actingAs($owner->user)->get("/programs/{$program->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Programs/Form')->where('program.name.ar', 'نادي التصفيف'));

        $this->actingAs($owner->user)->put("/programs/{$program->id}", $this->payload([
            'name' => ['en' => 'Blow-dry club+'],
            'use_business_colors' => false,
            'background_color' => '#0C4A6E', 'foreground_color' => '#FFFFFF', 'label_color' => '#BAE6FD',
            'stamp_icon' => 'star',
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $program->refresh();
        $this->assertSame('Blow-dry club+', $program->getTranslation('name', 'en'));
        $this->assertSame('#0C4A6E', $program->background_color);
        $this->assertSame('star', $program->stamp_icon);

        $this->actingAs($owner->user)->delete("/programs/{$program->id}")->assertRedirect('/programs');
        $this->assertSoftDeleted($program);
        $this->assertEqualsCanonicalizing(['program.created', 'program.updated', 'program.deleted'], AuditLog::pluck('action')->all());
    }

    public function test_validation_rules(): void
    {
        $owner = Employee::factory()->owner()->create();

        $this->actingAs($owner->user)->post('/programs', $this->payload([
            'name' => ['en' => ''],
            'stamps_required' => 51,
            'stamp_cooldown_minutes' => 10081,
            'max_stamps_per_day' => 0,
            'starts_at' => '2027-01-10',
            'ends_at' => '2027-01-01',
            'use_business_colors' => false,
            'background_color' => 'red',
        ]))->assertSessionHasErrors(['name.en', 'stamps_required', 'stamp_cooldown_minutes', 'max_stamps_per_day', 'ends_at', 'background_color']);
    }

    public function test_lowering_stamps_required_returns_warning_flash(): void
    {
        $owner = Employee::factory()->owner()->create();
        $program = LoyaltyProgram::factory()->for($owner->business)->create(['stamps_required' => 10]);
        LoyaltyCard::factory()->for($owner->business)->for($program, 'program')->create(['stamps_count' => 7]);
        LoyaltyCard::factory()->for($owner->business)->for($program, 'program')->create(['stamps_count' => 2]);

        $this->actingAs($owner->user)->put("/programs/{$program->id}", $this->payload(['stamps_required' => 5]))
            ->assertRedirect()
            ->assertSessionHas('warning');

        $this->actingAs($owner->user)->put("/programs/{$program->id}", $this->payload(['stamps_required' => 12]))
            ->assertSessionMissing('warning');
    }

    public function test_program_update_dispatches_card_design_changed(): void
    {
        Event::fake([CardDesignChanged::class]);
        $owner = Employee::factory()->owner()->create();
        $program = LoyaltyProgram::factory()->for($owner->business)->create();

        $this->actingAs($owner->user)->put("/programs/{$program->id}", $this->payload());

        Event::assertDispatched(CardDesignChanged::class, fn ($e) => $e->programId === $program->id);
    }

    public function test_items_crud(): void
    {
        $owner = Employee::factory()->owner()->create();
        $program = LoyaltyProgram::factory()->for($owner->business)->create();

        $this->actingAs($owner->user)->post("/programs/{$program->id}/items", ['name' => ['en' => 'Haircut', 'ar' => 'قص شعر'], 'is_active' => true])->assertRedirect();
        $item = LoyaltyProgramItem::sole();
        $this->assertSame('قص شعر', $item->getTranslation('name', 'ar'));
        $this->assertSame($owner->business_id, $item->business_id);

        $this->actingAs($owner->user)->put("/programs/{$program->id}/items/{$item->id}", ['name' => ['en' => 'Haircut & style'], 'is_active' => false])->assertRedirect();
        $this->assertFalse($item->fresh()->is_active);

        $this->actingAs($owner->user)->delete("/programs/{$program->id}/items/{$item->id}")->assertRedirect();
        $this->assertSame(0, LoyaltyProgramItem::count());
    }

    public function test_item_of_another_program_is_404(): void
    {
        $owner = Employee::factory()->owner()->create();
        $program = LoyaltyProgram::factory()->for($owner->business)->create();
        $other = LoyaltyProgram::factory()->for($owner->business)->create();
        $item = LoyaltyProgramItem::create(['business_id' => $owner->business_id, 'program_id' => $other->id, 'name' => ['en' => 'X']]);

        $this->actingAs($owner->user)->delete("/programs/{$program->id}/items/{$item->id}")->assertNotFound();
    }

    public function test_staff_cannot_view_programs(): void
    {
        $staff = Employee::factory()->staff()->create();

        $this->actingAs($staff->user)->get('/programs')->assertForbidden();
        $this->actingAs($staff->user)->post('/programs', $this->payload())->assertForbidden();
    }

    public function test_manager_can_manage_programs(): void
    {
        $manager = Employee::factory()->manager()->create();

        $this->actingAs($manager->user)->post('/programs', $this->payload())->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_other_business_program_404(): void
    {
        $owner = Employee::factory()->owner()->create();
        $foreign = LoyaltyProgram::factory()->create();

        $this->actingAs($owner->user)->get("/programs/{$foreign->id}/edit")->assertNotFound();
        $this->actingAs($owner->user)->put("/programs/{$foreign->id}", $this->payload())->assertNotFound();
        $this->actingAs($owner->user)->delete("/programs/{$foreign->id}")->assertNotFound();
        $this->assertNotSoftDeleted($foreign);
    }

    public function test_preview_strip_accepts_unsaved_design_overrides(): void
    {
        $owner = Employee::factory()->owner()->create();

        $this->actingAs($owner->user)
            ->get('/img/preview-strip.png?stamps=3&stamps_required=6&background=%230C4A6E&foreground=%23FFFFFF&icon=star&scale=1')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $this->actingAs($owner->user)->get('/img/preview-strip.png?background=red')->assertSessionHasErrors('background');
    }
}
