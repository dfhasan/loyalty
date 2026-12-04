<?php

namespace Tests\Unit;

use App\Support\Cards\CardTokens;
use App\Support\Cards\DisplayCode;
use PHPUnit\Framework\TestCase;

class CardTokensTest extends TestCase
{
    public function test_token_length_and_alphabet(): void
    {
        $token = CardTokens::generate();

        $this->assertSame(43, strlen($token));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $token);
        $this->assertNotSame($token, CardTokens::generate());
    }

    public function test_hash_is_sha256_hex(): void
    {
        $this->assertSame(hash('sha256', 'abc'), CardTokens::hash('abc'));
        $this->assertSame(64, strlen(CardTokens::hash(CardTokens::generate())));
    }

    public function test_display_code_format_and_determinism(): void
    {
        $serial = '9b2f6c1e-1a2b-4c3d-8e9f-0a1b2c3d4e5f';

        $code = DisplayCode::fromSerial($serial);

        $this->assertMatchesRegularExpression('/^LC-[0-9ABCDEFGHJKMNPQRSTVWXYZ]{6}$/', $code);
        $this->assertSame($code, DisplayCode::fromSerial($serial));
        $this->assertNotSame($code, DisplayCode::fromSerial('00000000-0000-4000-8000-000000000000'));
    }

    public function test_display_code_normalizes_user_input(): void
    {
        $this->assertSame('LC-7Q4K9X', DisplayCode::normalize(' lc 7q4k9x '));
        $this->assertSame('LC-7Q4K9X', DisplayCode::normalize('7Q4K9X'));
        $this->assertSame('LC-0Q1K9X', DisplayCode::normalize('lc-OQIK9X'), 'Crockford: O→0, I→1');
        $this->assertNull(DisplayCode::normalize('hello world'));
    }
}
