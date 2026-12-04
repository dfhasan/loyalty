<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CardImageTest extends TestCase
{
    use RefreshDatabase;

    public function test_strip_is_public_png_with_cache_headers(): void
    {
        $card = LoyaltyCard::factory()->create();

        $response = $this->get("/img/strip/{$card->serial}/2.png")->assertOk();

        $this->assertSame('image/png', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('max-age=300', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('public', $response->headers->get('Cache-Control'));
        $this->assertNotEmpty($etag = $response->headers->get('ETag'));
        $this->assertSame([750, 246], array_slice(getimagesizefromstring($response->getContent()), 0, 2));

        $this->get("/img/strip/{$card->serial}/2.png", ['If-None-Match' => $etag])->assertStatus(304);
    }

    public function test_etag_changes_when_a_stamp_is_added(): void
    {
        $card = LoyaltyCard::factory()->create();
        $before = $this->get("/img/strip/{$card->serial}/1.png")->headers->get('ETag');
        $card->update(['stamps_count' => 1]);

        $this->assertNotSame($before, $this->get("/img/strip/{$card->serial}/1.png")->headers->get('ETag'));
    }

    public function test_bad_scale_and_unknown_or_trashed_card_are_404(): void
    {
        $card = LoyaltyCard::factory()->create();
        $this->get("/img/strip/{$card->serial}/4.png")->assertNotFound();
        $this->get('/img/strip/00000000-0000-0000-0000-000000000000/1.png')->assertNotFound();
        $card->delete();
        $this->get("/img/strip/{$card->serial}/1.png")->assertNotFound();
    }

    public function test_preview_strip_for_own_program(): void
    {
        $owner = Employee::factory()->owner()->create();
        $program = LoyaltyProgram::factory()->for($owner->business)->create(['stamps_required' => 6]);

        $this->actingAs($owner->user)
            ->get("/img/preview-strip.png?program={$program->id}&stamps=3&scale=1")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }

    public function test_preview_strip_of_another_business_is_404(): void
    {
        $owner = Employee::factory()->owner()->create();
        $other = LoyaltyProgram::factory()->create();

        $this->actingAs($owner->user)->get("/img/preview-strip.png?program={$other->id}&stamps=1")->assertNotFound();
    }

    public function test_preview_requires_program_managers(): void
    {
        $staff = Employee::factory()->staff()->create();
        $program = LoyaltyProgram::factory()->for($staff->business)->create();

        $this->get("/img/preview-strip.png?program={$program->id}&stamps=1")->assertRedirect('/login');
        $this->actingAs($staff->user)->get("/img/preview-strip.png?program={$program->id}&stamps=1")->assertForbidden();
    }
}
