<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CardStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdjustCardRequest;
use App\Http\Requests\Admin\IssueCardRequest;
use App\Http\Requests\Admin\UpdateCardStatusRequest;
use App\Models\Customer;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Services\Audit\AuditLogger;
use App\Services\Cards\CardIssuer;
use App\Services\Cards\CardManager;
use Illuminate\Http\RedirectResponse;

class CardController extends Controller
{
    public function __construct(private CardManager $cards) {}

    /** Enroll an existing customer in another program. */
    public function store(IssueCardRequest $request, Customer $customer, CardIssuer $issuer, AuditLogger $audit): RedirectResponse
    {
        $program = LoyaltyProgram::findOrFail($request->integer('program_id'));
        $card = $issuer->issue($customer, $program);
        if ($card->wasRecentlyCreated) {
            $audit->log('card.issued', $card, ['program_id' => $program->id, 'customer_id' => $customer->id]);
        }

        return back()->with('success', __('Card issued.'));
    }

    public function adjust(AdjustCardRequest $request, LoyaltyCard $card): RedirectResponse
    {
        $this->cards->adjust($card, $request->user()->employee, $request->integer('quantity'), $request->string('note')->trim()->value());

        return back()->with('success', __('Stamps updated. The wallet card refreshes within a minute.'));
    }

    public function rotateQr(LoyaltyCard $card): RedirectResponse
    {
        $this->authorize('update', $card);
        $this->cards->rotateQr($card);

        return back()->with('success', __('New QR code issued. The old one no longer works.'));
    }

    public function updateStatus(UpdateCardStatusRequest $request, LoyaltyCard $card): RedirectResponse
    {
        $status = CardStatus::from($request->input('status'));
        $this->cards->setStatus($card, $status);

        return back()->with('success', $status === CardStatus::Suspended ? __('Card suspended.') : __('Card reactivated.'));
    }
}
