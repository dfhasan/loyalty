<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\TransactionResource;
use App\Models\LoyaltyTransaction;
use App\Support\Filters\TransactionFilter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Filters: type, employee, program, card, from, to (business-local dates). Staff get their own rows only. */
class TransactionController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        return TransactionResource::collection(
            TransactionFilter::apply(
                LoyaltyTransaction::query()->with(['card.customer', 'card.program', 'employee.user', 'item']),
                $request->only(['type', 'employee', 'program', 'card', 'from', 'to']),
                $user,
                $user->business()?->timezone ?: config('app.timezone'),
            )->paginate(min(100, max(1, $request->integer('per_page', 25))))->withQueryString(),
        );
    }
}
