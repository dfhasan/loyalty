<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Reporting\DashboardStats;
use Carbon\CarbonPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $business = $request->user()->business();

        // Platform admins without a business of their own land on the platform overview instead.
        if (! $business && $request->user()->isPlatformAdmin()) {
            return redirect()->route('platform.businesses.index');
        }
        $days = self::days($request);

        return Inertia::render('Dashboard', [
            'period' => $days,
            'periods' => DashboardStats::PERIODS,
            'stats' => $business ? DashboardStats::for($business, self::period($business->timezone, $days)) : null,
        ]);
    }

    public static function days(Request $request): int
    {
        $days = $request->integer('period', 30);

        return in_array($days, DashboardStats::PERIODS, true) ? $days : 30;
    }

    /** The last $days calendar days in the business's time zone, today included. */
    public static function period(?string $timezone, int $days): CarbonPeriod
    {
        $end = now($timezone ?: config('app.timezone'))->endOfDay();

        return CarbonPeriod::create($end->copy()->subDays($days - 1)->startOfDay(), $end);
    }
}
