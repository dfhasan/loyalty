<?php

namespace Tests\Feature\Admin;

use App\Models\Employee;
use App\Models\LoyaltyProgram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProgramPosterTest extends TestCase
{
    use RefreshDatabase;

    public function test_poster_carries_join_qr_for_own_program(): void
    {
        $owner = Employee::factory()->owner()->create();
        $program = LoyaltyProgram::factory()->for($owner->business)->create();

        $this->actingAs($owner->user)->get("/programs/{$program->id}/poster")->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Programs/Poster')
                ->where('join_url', url("/join/{$owner->business->slug}/{$program->id}"))
                ->where('qr_svg', fn ($svg) => str_starts_with($svg, '<svg')));
    }

    public function test_poster_of_other_business_program_is_404(): void
    {
        $owner = Employee::factory()->owner()->create();
        $other = LoyaltyProgram::factory()->create();

        $this->actingAs($owner->user)->get("/programs/{$other->id}/poster")->assertNotFound();
    }
}
