<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $employee = $user->employee;
        $business = $user->business();

        return response()->json([
            'user' => $user->only(['id', 'name', 'email', 'locale']),
            'employee' => $employee ? ['id' => $employee->id, 'role' => $employee->role->value, 'can_scan' => $employee->canScan()] : null,
            'business' => $business?->only(['id', 'name', 'slug', 'default_locale', 'timezone']),
        ]);
    }
}
