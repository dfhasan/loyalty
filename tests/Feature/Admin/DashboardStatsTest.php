<?php

namespace Tests\Feature\Admin;

use App\Models\Business;
use App\Models\Employee;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyTransaction;
use App\Services\Reporting\DashboardStats;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardStatsTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private LoyaltyCard $card;

    protected function setUp(): void
    {
        parent::setUp();
        // 2026-12-04 10:00 UTC is 13:00 in Kuwait (UTC+3).
        $this->travelTo(CarbonImmutable::parse('2026-12-04 10:00:00', 'UTC'));
        $this->business = Business::factory()->create(['timezone' => 'Asia/Kuwait']);
        $program = LoyaltyProgram::factory()->for($this->business)->create();
        $this->card = LoyaltyCard::factory()->for($program, 'program')->create();
    }

    private function tx(string $type, string $utc, ?LoyaltyCard $card = null): void
    {
        $card ??= $this->card;
        $t = new LoyaltyTransaction(['business_id' => $card->business_id, 'card_id' => $card->id, 'type' => $type, 'quantity' => 1]);
        $t->created_at = CarbonImmutable::parse($utc, 'UTC');
        $t->save();
    }

    private function period(int $days): CarbonPeriod
    {
        $end = now('Asia/Kuwait')->endOfDay();

        return CarbonPeriod::create($end->copy()->subDays($days - 1)->startOfDay(), $end);
    }

    public function test_kpis_count_only_own_business(): void
    {
        $this->tx('stamp', '2026-12-03 09:00');
        $this->tx('reward_redeemed', '2026-12-03 09:05');
        $foreign = LoyaltyCard::factory()->create();
        $this->tx('stamp', '2026-12-03 09:00', $foreign);
        $this->tx('stamp', '2026-12-03 10:00', $foreign);

        $stats = DashboardStats::for($this->business, $this->period(30));

        $this->assertSame(1, $stats['kpis']['customers']);
        $this->assertSame(1, $stats['kpis']['active_cards']);
        $this->assertSame(1, $stats['kpis']['stamps']);
        $this->assertSame(1, $stats['kpis']['rewards_redeemed']);
        $this->assertSame(1, $stats['top_programs'][0]['stamps']);
        $this->assertCount(2, $stats['recent']);
    }

    public function test_recent_activity_is_newest_first_by_time_not_id(): void
    {
        $this->tx('stamp', '2026-12-04 09:00'); // lower id, newer
        $this->tx('stamp', '2026-11-20 09:00'); // higher id, older (e.g. imported or backdated)

        $recent = DashboardStats::for($this->business, $this->period(30))['recent'];

        $this->assertStringStartsWith('2026-12-04', $recent[0]['at']);
        $this->assertStringStartsWith('2026-11-20', $recent[1]['at']);
    }

    public function test_stamps_per_day_zero_filled_in_business_timezone(): void
    {
        // 22:30 UTC on Dec 2 is already Dec 3 in Kuwait.
        $this->tx('stamp', '2026-12-02 22:30');
        $this->tx('stamp', '2026-12-02 20:00'); // 23:00 Kuwait, still Dec 2

        $days = DashboardStats::for($this->business, $this->period(7))['stamps_per_day'];

        $this->assertCount(7, $days);
        $this->assertSame('2026-11-28', $days[0]['date']);
        $this->assertSame('2026-12-04', $days[6]['date']);
        $byDate = array_column($days, 'count', 'date');
        $this->assertSame(1, $byDate['2026-12-02']);
        $this->assertSame(1, $byDate['2026-12-03']);
        $this->assertSame(0, $byDate['2026-12-01']);
    }

    public function test_delta_vs_previous_period(): void
    {
        // Previous 7-day window (Nov 21–27): 2 stamps. Current (Nov 28–Dec 4): 3 stamps.
        $this->tx('stamp', '2026-11-22 09:00');
        $this->tx('stamp', '2026-11-25 09:00');
        foreach (['2026-11-29 09:00', '2026-12-01 09:00', '2026-12-04 08:00'] as $at) {
            $this->tx('stamp', $at);
        }

        $kpis = DashboardStats::for($this->business, $this->period(7))['kpis'];

        $this->assertSame(3, $kpis['stamps']);
        $this->assertEqualsWithDelta(50.0, $kpis['deltas']['stamps'], 0.01);
        $this->assertNull($kpis['deltas']['rewards_redeemed']); // nothing to compare with
    }

    public function test_dashboard_page_props_shape(): void
    {
        $owner = Employee::factory()->for($this->business)->owner()->create();
        $this->tx('stamp', '2026-12-04 08:00');

        $this->actingAs($owner->user)->get('/dashboard?period=7')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Dashboard')
                ->where('period', 7)
                ->has('stats.kpis.deltas')
                ->has('stats.stamps_per_day', 7)
                ->has('stats.rewards', 7)
                ->has('stats.top_programs', 1)
                ->has('stats.recent', 1, fn (Assert $r) => $r->hasAll(['type', 'customer', 'employee', 'at'])->etc()));

        // Unknown presets fall back to 30 days.
        $this->actingAs($owner->user)->get('/dashboard?period=12')
            ->assertInertia(fn (Assert $p) => $p->where('period', 30)->has('stats.stamps_per_day', 30));
    }
}
