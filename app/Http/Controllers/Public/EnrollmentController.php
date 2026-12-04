<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\Public\EnrollRequest;
use App\Models\Business;
use App\Models\LoyaltyProgram;
use App\Notifications\CardLinkNotification;
use App\Services\Cards\CardIssuer;
use App\Services\Customers\CustomerRegistrar;
use App\Services\Wallet\CardDesign;
use App\Support\Locale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

/** Public "join the program" page, reached from a link or the QR poster at the counter. */
class EnrollmentController extends Controller
{
    public function show(Business $business, int $program): Response
    {
        $program = $this->program($business, $program);
        $design = CardDesign::preview($program, 0);
        $locale = app()->getLocale();

        return Inertia::render('Public/Join', [
            'available' => $this->open($business, $program),
            'business' => ['name' => $business->name, 'slug' => $business->slug, 'logo_url' => $business->logoUrl()],
            'program' => [
                'id' => $program->id,
                'name' => $this->text($program, 'name', $locale),
                'description' => $this->text($program, 'description', $locale),
                'reward_title' => $this->text($program, 'reward_title', $locale),
                'terms' => $this->text($program, 'terms', $locale),
                'stamps_required' => $program->stamps_required,
            ],
            'design' => ['background' => $design->background, 'foreground' => $design->foreground, 'label' => $design->label],
        ]);
    }

    public function store(EnrollRequest $request, Business $business, int $program, CustomerRegistrar $registrar, CardIssuer $issuer): RedirectResponse
    {
        if ($request->isBot()) {
            return redirect()->route('join.thanks');
        }

        $program = $this->program($business, $program);
        abort_unless($this->open($business, $program), 410);

        $data = $request->validated();
        $data['locale'] ??= app()->getLocale();

        [$customer, $card] = DB::transaction(function () use ($registrar, $issuer, $business, $program, $data) {
            $customer = $registrar->findOrCreate($business, $data, completeContact: false);

            return [$customer, $issuer->issue($customer, $program)];
        });

        if ($customer->wasRecentlyCreated) {
            return redirect()->to('/c/'.$card->publicToken());
        }

        // The details belong to an existing customer: never show their card to whoever typed them.
        // Mail the link to the address on file instead, at most once per 10 minutes per card.
        if ($customer->email && RateLimiter::attempt('card-link:'.$card->id, 1, fn () => true, 600)) {
            $customer->notify(new CardLinkNotification($card));
        }

        return redirect()->route('join.existing', ['business' => $business->slug, 'program' => $program->id]);
    }

    public function existing(Business $business, int $program): Response
    {
        $program = $this->program($business, $program);

        return Inertia::render('Public/JoinNotice', [
            'variant' => 'existing',
            'business' => ['name' => $business->name, 'logo_url' => $business->logoUrl()],
        ]);
    }

    public function thanks(): Response
    {
        return Inertia::render('Public/JoinNotice', ['variant' => 'thanks', 'business' => null]);
    }

    /** Sign-ups need a running program at a business that is not suspended. */
    private function open(Business $business, LoyaltyProgram $program): bool
    {
        return $program->isRunning() && ! $business->isSuspended();
    }

    /** Guests have no tenant, so look the program up explicitly within the business in the URL. */
    private function program(Business $business, int $id): LoyaltyProgram
    {
        return LoyaltyProgram::withoutGlobalScope('business')
            ->where('business_id', $business->id)
            ->findOrFail($id);
    }

    private function text(LoyaltyProgram $program, string $field, string $locale): ?string
    {
        $value = $program->getTranslation($field, $locale, false) ?: $program->getTranslation($field, Locale::DEFAULT, false);

        return $value !== '' ? $value : null;
    }
}
