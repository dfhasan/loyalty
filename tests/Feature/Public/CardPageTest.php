<?php

namespace Tests\Feature\Public;

use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\TestCertificates;
use Tests\TestCase;

class CardPageTest extends TestCase
{
    use RefreshDatabase;

    private LoyaltyCard $card;

    protected function setUp(): void
    {
        parent::setUp();
        config(['wallet.apple.pass_type_identifier' => null, 'wallet.google.issuer_id' => null]);
        $program = LoyaltyProgram::factory()->create(['stamps_required' => 6]);
        $this->card = LoyaltyCard::factory()->for($program, 'program')->stamps(4)->create();
        $this->card->customer->update(['name' => 'Layla Hassan', 'phone' => '+96599991234', 'email' => 'layla@private.test']);
    }

    private function url(string $suffix = ''): string
    {
        return '/c/'.$this->card->publicToken().$suffix;
    }

    public function test_card_page_shows_card_with_real_qr(): void
    {
        $this->get($this->url())->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Public/Card')
                ->where('card.stamps_count', 4)
                ->where('card.stamps_required', 6)
                ->where('card.display_code', $this->card->display_code)
                ->where('card.qr_svg', fn ($svg) => str_starts_with($svg, '<svg'))
                ->where('card.progress', fn ($text) => str_contains($text, '2'))
                ->where('card.first_name', 'Layla')
                ->has('design.background'));
    }

    public function test_card_page_speaks_customer_language(): void
    {
        $this->card->customer->update(['locale' => 'ar']);

        $this->get($this->url())->assertInertia(fn (Assert $p) => $p->where('locale', 'ar')->where('dir', 'rtl'));
    }

    public function test_card_page_never_leaks_contact_details(): void
    {
        $html = $this->get($this->url())->assertOk()->getContent();

        $this->assertStringNotContainsString('+96599991234', $html);
        $this->assertStringNotContainsString('layla@private.test', $html);
        $this->assertStringNotContainsString('Hassan', $html);
    }

    public function test_card_page_hides_wallet_buttons_when_unconfigured(): void
    {
        $this->get($this->url())->assertInertia(fn (Assert $p) => $p
            ->where('wallet.apple_url', null)
            ->where('wallet.google_url', null));
    }

    public function test_card_page_shows_wallet_buttons_when_configured(): void
    {
        TestCertificates::configureApple();
        TestCertificates::configureGoogle();

        $this->get($this->url())->assertInertia(fn (Assert $p) => $p
            ->where('wallet.apple_url', route('wallet.apple.download', $this->card->publicToken()))
            ->where('wallet.google_url', route('wallet.google.save', $this->card->publicToken())));
    }

    public function test_card_page_noindex_header(): void
    {
        $this->get($this->url())
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('Referrer-Policy', 'no-referrer');
    }

    public function test_unknown_token_404(): void
    {
        $this->get('/c/'.str_repeat('x', 43))->assertNotFound();
        $this->getJson('/c/'.str_repeat('x', 43).'/state')->assertNotFound();
    }

    public function test_suspended_card_shows_no_qr(): void
    {
        $this->card->update(['status' => 'suspended']);

        $this->get($this->url())->assertOk()->assertInertia(fn (Assert $p) => $p->where('card.status', 'suspended')->where('card.qr_svg', null));
    }

    public function test_state_endpoint_returns_counts_only(): void
    {
        $this->getJson($this->url('/state'))->assertOk()
            ->assertExactJsonStructure(['stamps_count', 'stamps_required', 'rewards_available', 'status', 'updated_at'])
            ->assertJsonPath('stamps_count', 4)
            ->assertHeader('Cache-Control', 'no-store, private');
    }
}
