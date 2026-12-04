<?php

namespace Tests\Unit;

use App\Support\PhoneNumber;
use PHPUnit\Framework\TestCase;

class PhoneNumberTest extends TestCase
{
    public function test_phone_variants_normalize_equal(): void
    {
        $expected = '+96599991234';

        $this->assertSame($expected, PhoneNumber::normalize('+965 9999-1234'));
        $this->assertSame($expected, PhoneNumber::normalize('0096599991234'));
        $this->assertSame($expected, PhoneNumber::normalize('+96599991234'));
        $this->assertSame($expected, PhoneNumber::normalize('(+965) 9999 1234'));
    }

    public function test_arabic_indic_digits_are_converted(): void
    {
        $this->assertSame('+96599991234', PhoneNumber::normalize('+٩٦٥٩٩٩٩١٢٣٤'));
    }

    public function test_local_number_without_country_code_is_kept_as_digits(): void
    {
        $this->assertSame('99991234', PhoneNumber::normalize('9999 1234'));
    }

    public function test_too_short_or_empty_is_null(): void
    {
        $this->assertNull(PhoneNumber::normalize('12345'));
        $this->assertNull(PhoneNumber::normalize(''));
        $this->assertNull(PhoneNumber::normalize(null));
        $this->assertNull(PhoneNumber::normalize('call me'));
    }
}
