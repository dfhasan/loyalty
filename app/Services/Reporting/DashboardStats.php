<?php

namespace App\Services\Reporting;

use App\Enums\CardStatus;
use App\Enums\TransactionType;
use App\Models\Business;
use App\Models\Customer;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyTransaction;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Dashboard numbers, all from the append-only transaction ledger. Days are the business's
 * calendar days; bucketing happens in PHP so it is identical on MySQL and SQLite and needs no
 * database time-zone tables. Cached 60 s per business and period.
 */
final class DashboardStats
{
    public const PERIODS = [7, 30, 90];

    public static function for(Business $business, CarbonPeriod $period): array
    {
        $tz = $business->timezone ?: config('app.timezone');
        $start = CarbonImmutable::instance($period->getStartDate())->setTimezone($tz)->startOfDay();
        $end = CarbonImmutable::instance($period->getEndDate())->setTimezone($tz)->endOfDay();

        return Cache::remember(
            "dashboard:{$business->id}:{$start->toDateString()}:{$end->toDateString()}",
            60,
            fn () => self::compute($business->id, $tz, $start, $end),
        );
    }

    private static function compute(int $businessId, string $tz, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $days = (int) $start->diffInDays($end->addSecond()->startOfDay(), true);
        $prevStart = $start->subDays($days);
        $prevEnd = $start->subSecond();

        $tx = fn () => LoyaltyTransaction::withoutGlobalScope('business')->where('business_id', $businessId);
        $between = fn (Builder $q, $from, $to) => $q->whereBetween('created_at', [$from->utc(), $to->utc()]);
        $count = fn (TransactionType $type, $from, $to) => $between($tx()->where('type', $type), $from, $to)->count();
        $customers = fn () => Customer::withoutGlobalScope('business')->where('business_id', $businessId);

        $stamps = $count(TransactionType::Stamp, $start, $end);
        $redeemed = $count(TransactionType::RewardRedeemed, $start, $end);
        $newCustomers = $between($customers(), $start, $end)->count();

        $kpis = [
            'customers' => $customers()->count(),
            'active_cards' => LoyaltyCard::withoutGlobalScope('business')->where('business_id', $businessId)->where('status', CardStatus::Active)->count(),
            'stamps' => $stamps,
            'rewards_redeemed' => $redeemed,
            'new_customers' => $newCustomers,
            'deltas' => [
                'customers' => self::delta($newCustomers, $between($customers(), $prevStart, $prevEnd)->count()),
                'stamps' => self::delta($stamps, $count(TransactionType::Stamp, $prevStart, $prevEnd)),
                'rewards_redeemed' => self::delta($redeemed, $count(TransactionType::RewardRedeemed, $prevStart, $prevEnd)),
            ],
        ];

        // Per-day buckets, zero-filled.
        $buckets = [];
        for ($d = $start; $d->lte($end); $d = $d->addDay()) {
            $buckets[$d->toDateString()] = ['stamp' => 0, 'reward_issued' => 0, 'reward_redeemed' => 0];
        }
        $rows = $between($tx(), $start, $end)
            ->whereIn('type', [TransactionType::Stamp, TransactionType::RewardIssued, TransactionType::RewardRedeemed])
            ->toBase()->select(['type', 'created_at'])->cursor();
        foreach ($rows as $row) {
            $day = CarbonImmutable::parse($row->created_at, 'UTC')->setTimezone($tz)->toDateString();
            if (isset($buckets[$day][$row->type])) {
                $buckets[$day][$row->type]++;
            }
        }

        $topPrograms = LoyaltyTransaction::withoutGlobalScope('business')
            ->where('loyalty_transactions.business_id', $businessId)
            ->whereBetween('loyalty_transactions.created_at', [$start->utc(), $end->utc()])
            ->whereIn('loyalty_transactions.type', [TransactionType::Stamp, TransactionType::RewardRedeemed])
            ->join('loyalty_cards', 'loyalty_cards.id', '=', 'loyalty_transactions.card_id')
            ->groupBy('loyalty_cards.program_id')
            ->selectRaw("loyalty_cards.program_id, sum(case when loyalty_transactions.type = 'stamp' then 1 else 0 end) as stamps, sum(case when loyalty_transactions.type = 'reward_redeemed' then 1 else 0 end) as redemptions")
            ->orderByDesc('stamps')->limit(5)->toBase()->get();
        $names = LoyaltyProgram::withoutGlobalScope('business')->withTrashed()->whereIn('id', $topPrograms->pluck('program_id'))->get()->keyBy('id');

        $recent = $tx()->with(['card.customer', 'employee.user'])
            ->whereIn('type', [TransactionType::Stamp, TransactionType::RewardRedeemed, TransactionType::Adjustment])
            ->latest('created_at')->latest('id')->limit(8)->get(); // newest first by time; id breaks ties

        return [
            'kpis' => $kpis,
            'stamps_per_day' => array_map(fn ($date, $b) => ['date' => $date, 'count' => $b['stamp']], array_keys($buckets), $buckets),
            'rewards' => array_map(fn ($date, $b) => ['date' => $date, 'issued' => $b['reward_issued'], 'redeemed' => $b['reward_redeemed']], array_keys($buckets), $buckets),
            'top_programs' => $topPrograms->map(fn ($r) => [
                'id' => (int) $r->program_id,
                'name' => (string) ($names[$r->program_id]?->name ?? '—'),
                'stamps' => (int) $r->stamps,
                'redemptions' => (int) $r->redemptions,
            ])->values()->all(),
            // Display names only: the dashboard is visible to every employee.
            'recent' => $recent->map(fn (LoyaltyTransaction $t) => [
                'type' => $t->type->value,
                'quantity' => $t->quantity,
                'customer' => $t->card?->customer?->displayName() ?? '—',
                'customer_id' => $t->card?->customer_id,
                'employee' => $t->employee ? ($t->employee->user?->name ?? $t->employee->email) : null,
                'at' => $t->created_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /** Percentage change; null when there is no previous value to compare with. */
    private static function delta(int $current, int $previous): ?float
    {
        return $previous === 0 ? null : round(($current - $previous) / $previous * 100, 1);
    }
}
