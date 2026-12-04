<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyTransaction;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TestCertificates;
use Tests\TestCase;

class DemoAndDoctorTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeder_runs(): void
    {
        $this->seed(DemoSeeder::class);

        $this->assertSame(2, Business::count());
        $this->assertTrue(User::where('email', 'admin@loyalty.test')->value('is_platform_admin'));
        $this->assertSame(2, User::where('email', 'like', '%@lumiere.test')->where('email', 'like', 'owner@%')->count() + User::where('email', 'owner@brewlab.test')->count());

        // Card state agrees with the ledger the seeder wrote.
        foreach (LoyaltyCard::withoutGlobalScopes()->with('program')->get() as $card) {
            $stamps = LoyaltyTransaction::withoutGlobalScopes()->where('card_id', $card->id)->where('type', 'stamp')->count();
            $this->assertSame($stamps, $card->lifetime_stamps);
            $this->assertLessThan($card->program->stamps_required, $card->stamps_count);
        }
        $this->assertGreaterThan(100, LoyaltyTransaction::withoutGlobalScopes()->count());
    }

    public function test_wallet_doctor_reports_unconfigured_without_crashing(): void
    {
        config(['wallet.apple.pass_type_identifier' => null, 'wallet.google.issuer_id' => null]);

        $this->artisan('wallet:doctor')
            ->expectsOutputToContain('Apple Wallet: not configured')
            ->expectsOutputToContain('Google Wallet: not configured')
            ->assertExitCode(1);
    }

    /** The test chain is self-made, so everything passes except the check that the WWDR cert is Apple's. */
    public function test_wallet_doctor_checks_real_files_flags_non_apple_wwdr_and_prints_no_secrets(): void
    {
        $apple = TestCertificates::configureApple();
        TestCertificates::configureGoogle();
        config(['wallet.apple.web_service_url' => 'https://loyalty.test/api/apple']);

        $this->artisan('wallet:doctor')
            ->expectsOutputToContain('Apple Wallet: configured')
            ->expectsOutputToContain('Private key matches the certificate')
            ->expectsOutputToContain('Google Wallet: configured')
            ->doesntExpectOutputToContain('BEGIN')
            ->expectsOutputToContain('Certificate UID matches the Pass Type ID')
            ->expectsOutputToContain('WWDR certificate is Apple Worldwide Developer Relations')
            ->doesntExpectOutputToContain((string) $apple['password'])
            ->assertExitCode(1);
    }
}
