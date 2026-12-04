<?php

namespace Tests\Unit;

use App\Support\Branding\Contrast;
use PHPUnit\Framework\TestCase;

class ContrastTest extends TestCase
{
    public function test_contrast_black_white_is_21(): void
    {
        $this->assertEqualsWithDelta(21.0, Contrast::ratio('#000000', '#FFFFFF'), 0.01);
        $this->assertEqualsWithDelta(1.0, Contrast::ratio('#888888', '#888888'), 0.01);
    }

    public function test_nearest_compliant_meets_minimum(): void
    {
        $this->assertGreaterThanOrEqual(4.5, Contrast::ratio(Contrast::nearestCompliant('#777777', '#888888'), '#888888'));
        $this->assertGreaterThanOrEqual(4.5, Contrast::ratio(Contrast::nearestCompliant('#FFD6E0', '#FFFFFF'), '#FFFFFF'));
        $this->assertGreaterThanOrEqual(3.0, Contrast::ratio(Contrast::nearestCompliant('#3B82F6', '#1E3A8A', 3.0), '#1E3A8A'));
    }

    public function test_compliant_colour_is_returned_unchanged(): void
    {
        $this->assertSame('#FFFFFF', Contrast::nearestCompliant('#ffffff', '#111827'));
    }

    public function test_accepts_short_hex(): void
    {
        $this->assertEqualsWithDelta(21.0, Contrast::ratio('#000', '#fff'), 0.01);
    }
}
