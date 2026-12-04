<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Admin\DashboardController as AdminDashboard;
use App\Http\Controllers\Controller;
use App\Services\Reporting\DashboardStats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GET /api/v1/dashboard/stats?period=7|30|90 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $business = $request->user()->business();
        $days = AdminDashboard::days($request);

        return response()->json([
            'period' => $days,
            'data' => DashboardStats::for($business, AdminDashboard::period($business->timezone, $days)),
        ]);
    }
}
