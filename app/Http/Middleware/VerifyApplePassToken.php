<?php

namespace App\Http\Middleware;

use App\Models\LoyaltyCard;
use App\Models\WalletPass;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Apple web service auth: `Authorization: ApplePass <authenticationToken>` must match the token
 * minted into that serial's pass. Trashed cards still authenticate so devices can fetch the
 * voided pass. The resolved WalletPass is put on the request as `walletPass`.
 */
class VerifyApplePassToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $header = (string) $request->header('Authorization');
        $token = str_starts_with($header, 'ApplePass ') ? trim(substr($header, 10)) : '';

        $card = LoyaltyCard::withoutGlobalScope('business')->withTrashed()
            ->where('serial', (string) $request->route('serial'))
            ->first();
        $wallet = $card
            ? WalletPass::where('card_id', $card->id)->where('platform', WalletPass::APPLE)->first()
            : null;

        $expected = $wallet?->authentication_token_hash ?? str_repeat('0', 64);
        if ($token === '' || ! hash_equals($expected, hash('sha256', $token)) || ! $wallet) {
            return response('', 401);
        }

        $request->attributes->set('walletPass', $wallet);

        return $next($request);
    }
}
