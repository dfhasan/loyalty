<?php

namespace Tests\Unit;

use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Services\Wallet\CardDesign;
use App\Services\Wallet\StripImageRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StripImageRendererTest extends TestCase
{
    use RefreshDatabase;

    private function design(int $count, int $required, bool $ready = false, string $icon = 'scissors'): CardDesign
    {
        return new CardDesign(
            background: '#1F2937',
            foreground: '#FFFFFF',
            label: '#D1D5DB',
            icon: $icon,
            customIconPath: null,
            stampsRequired: $required,
            stampsCount: $count,
            rewardReady: $ready,
        );
    }

    public function test_render_dimensions_per_scale(): void
    {
        $renderer = new StripImageRenderer;
        foreach ([1 => [375, 123], 2 => [750, 246], 3 => [1125, 369]] as $scale => [$w, $h]) {
            [$width, $height] = getimagesizefromstring($renderer->render($this->design(2, 8), $scale));
            $this->assertSame([$w, $h], [$width, $height], "scale {$scale}");
        }
    }

    public function test_render_is_deterministic(): void
    {
        $renderer = new StripImageRenderer;
        $this->assertSame(
            md5($renderer->render($this->design(3, 10), 2)),
            md5($renderer->render($this->design(3, 10), 2)),
        );
        $this->assertNotSame(
            md5($renderer->render($this->design(3, 10), 2)),
            md5($renderer->render($this->design(4, 10), 2)),
        );
    }

    public function test_filled_slot_pixel_uses_foreground(): void
    {
        $design = $this->design(1, 4, icon: 'check');
        [$x, $y] = StripImageRenderer::slotCenters($design, 1)[0];
        $img = imagecreatefromstring((new StripImageRenderer)->render($design, 1));

        // Sample just inside the filled circle's rim (the centre may be the icon cut-out).
        $radius = StripImageRenderer::slotRadius($design, 1);
        $rgb = imagecolorsforindex($img, imagecolorat($img, (int) round($x - $radius * 0.8), (int) round($y)));

        $this->assertGreaterThan(220, $rgb['red']);
        $this->assertGreaterThan(220, $rgb['green']);
        $this->assertGreaterThan(220, $rgb['blue']);
    }

    public function test_empty_slot_centre_is_background_like(): void
    {
        $design = $this->design(1, 4);
        [$x, $y] = StripImageRenderer::slotCenters($design, 1)[1];
        $rgb = imagecolorsforindex($img = imagecreatefromstring((new StripImageRenderer)->render($design, 1)), imagecolorat($img, (int) $x, (int) $y));

        $this->assertLessThan(90, $rgb['red']);
    }

    public function test_slot_layout_rows(): void
    {
        $this->assertCount(10, StripImageRenderer::slotCenters($this->design(0, 10), 1));
        $centers = StripImageRenderer::slotCenters($this->design(0, 14), 1);
        $this->assertCount(14, $centers);
        $this->assertCount(2, array_unique(array_map(fn ($c) => (int) round($c[1]), $centers)));
        $this->assertSame([], StripImageRenderer::slotCenters($this->design(0, 30), 1));
    }

    public function test_over_twenty_renders_without_error(): void
    {
        $png = (new StripImageRenderer)->render($this->design(30, 50), 2);
        $this->assertSame([750, 246], array_slice(getimagesizefromstring($png), 0, 2));
    }

    public function test_reward_ready_and_every_icon_render(): void
    {
        $renderer = new StripImageRenderer;
        foreach (CardDesign::ICONS as $icon) {
            $this->assertNotEmpty($renderer->render($this->design(0, 6, true, $icon), 1));
        }
    }

    public function test_design_from_card_prefers_program_colours(): void
    {
        $card = LoyaltyCard::factory()->create(['stamps_count' => 2]);
        $card->business->update(['background_color' => '#111111', 'foreground_color' => '#FFFFFF', 'stamp_icon' => 'coffee']);
        $card->program->update(['background_color' => '#7C2D12', 'stamps_required' => 6]);

        $design = CardDesign::fromCard($card->fresh());

        $this->assertSame('#7C2D12', $design->background);
        $this->assertSame('#FFFFFF', $design->foreground);
        $this->assertSame('coffee', $design->icon);
        $this->assertSame(6, $design->stampsRequired);
        $this->assertSame(2, $design->stampsCount);
        $this->assertFalse($design->rewardReady);
    }

    public function test_preview_uses_program(): void
    {
        $program = LoyaltyProgram::factory()->create(['stamps_required' => 5]);
        $design = CardDesign::preview($program, 5);

        $this->assertSame(5, $design->stampsCount);
        $this->assertTrue($design->rewardReady);
    }
}
