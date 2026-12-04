<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\Loyalty\InvalidCardException;
use App\Exceptions\Loyalty\TooManyFailedScansException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ScanRequest;
use App\Http\Resources\CardSummaryResource;
use App\Http\Resources\ScanResultResource;
use App\Services\Loyalty\CardResolver;
use App\Services\Loyalty\RedemptionService;
use App\Services\Loyalty\StampService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Staff scanning endpoints. Used by the API (Sanctum token) and by the web scanner (session),
 * which share this controller and therefore the exact same responses and error envelope.
 */
class ScanController extends Controller
{
    public const FAILURE_LIMIT = 10;

    public function lookup(ScanRequest $request, CardResolver $resolver, StampService $stamps): CardSummaryResource
    {
        return $this->guarded($request, function () use ($request, $resolver, $stamps) {
            $card = $resolver->resolve($request->employee(), $request->string('qr_token'));

            return new CardSummaryResource($card, $stamps->eligibility($card));
        });
    }

    public function stamp(ScanRequest $request, StampService $stamps): ScanResultResource
    {
        return $this->guarded($request, fn () => new ScanResultResource($stamps->addStamp(
            $request->employee(),
            $request->string('qr_token'),
            $request->string('idempotency_key'),
            $request->integer('program_item_id') ?: null,
        )));
    }

    public function redeem(ScanRequest $request, RedemptionService $redemptions): ScanResultResource
    {
        return $this->guarded($request, fn () => new ScanResultResource($redemptions->redeem(
            $request->employee(),
            $request->string('qr_token'),
            $request->string('idempotency_key'),
            $request->integer('reward_id') ?: null,
        )));
    }

    /** Failed lookups are counted per employee + IP; past the limit we refuse before touching the database. */
    private function guarded(Request $request, Closure $action): mixed
    {
        $key = 'scan-failures:'.$request->user()->id.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::FAILURE_LIMIT)) {
            throw new TooManyFailedScansException(['retry_after_seconds' => RateLimiter::availableIn($key)]);
        }

        try {
            return $action();
        } catch (InvalidCardException $e) {
            RateLimiter::hit($key, 60);
            throw $e;
        }
    }
}
