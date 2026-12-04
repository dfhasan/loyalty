<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\IssueTokenRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Issues a Sanctum token for a scanner device or an integration. */
class AuthTokenController extends Controller
{
    public function store(IssueTokenRequest $request): JsonResponse
    {
        $user = User::where('email', $request->string('email')->lower())->first();

        if (! $user || ! Hash::check($request->string('password'), $user->password)) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        if (! $user->employee) {
            return response()->json(['error' => ['code' => 'no_business', 'message' => __('Your account is not linked to a business.')]], 403);
        }

        $token = $user->createToken($request->string('device_name'));

        return response()->json(['token' => $token->plainTextToken]);
    }
}
