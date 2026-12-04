<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CardStatus;
use App\Enums\RewardStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCustomerRequest;
use App\Http\Requests\Admin\UpdateCustomerRequest;
use App\Models\Customer;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyTransaction;
use App\Services\Customers\CustomerManager;
use App\Services\Wallet\CardDesign;
use App\Support\Cards\QrSvg;
use App\Support\Filters\CustomerSearch;
use App\Support\Locale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function __construct(private CustomerManager $customers) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Customer::class);
        $filters = $request->only(['search', 'program', 'status', 'sort', 'dir']);

        $customers = CustomerSearch::apply(Customer::query()->with('cards.program'), $filters)
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Customer $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'email' => $c->email,
                'phone' => $c->phone,
                'created_at' => $c->created_at?->toIso8601String(),
                'last_visit' => $c->cards->max('last_stamped_at')?->toIso8601String(),
                'cards' => $c->cards->map(fn (LoyaltyCard $card) => [
                    'id' => $card->id,
                    'program' => $card->program?->name,
                    'stamps_count' => $card->stamps_count,
                    'stamps_required' => $card->program?->stamps_required,
                    'rewards_available' => $card->rewards_available,
                    'status' => $card->status->value,
                ])->values(),
            ]);

        return Inertia::render('Customers/Index', [
            'customers' => $customers,
            'filters' => (object) $filters,
            'programs' => $this->programOptions(),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Customer::class);

        return Inertia::render('Customers/Form', ['customer' => null, 'programs' => $this->programOptions(activeOnly: true)]);
    }

    public function store(StoreCustomerRequest $request): RedirectResponse
    {
        [$customer] = $this->customers->create($request->user()->business(), $request->validated(), $request->program());

        return redirect()->route('customers.show', $customer)->with('success', $customer->wasRecentlyCreated
            ? __('Customer added.')
            : __('This customer was already registered, so we opened their profile.'));
    }

    public function show(Customer $customer): Response
    {
        $this->authorize('view', $customer);

        $cards = $customer->cards()->with('program')->orderBy('id')->get();
        $logo = $customer->business()->first()?->logoUrl();
        $businessName = $customer->business()->value('name');

        return Inertia::render('Customers/Show', [
            'customer' => [
                ...$customer->only(['id', 'name', 'email', 'phone', 'locale', 'marketing_consent']),
                'created_at' => $customer->created_at?->toIso8601String(),
            ],
            'cards' => $cards->map(fn (LoyaltyCard $card) => $this->cardPayload($card, $logo, $businessName))->values(),
            'timeline' => LoyaltyTransaction::query()
                ->whereIn('card_id', $cards->pluck('id'))
                ->with(['employee.user', 'item', 'card.program'])
                ->latest('id')->limit(50)->get()
                ->map(fn (LoyaltyTransaction $t) => [
                    'id' => $t->id,
                    'type' => $t->type->value,
                    'quantity' => $t->quantity,
                    'note' => $t->note,
                    'created_at' => $t->created_at?->toIso8601String(),
                    'program' => $t->card?->program?->name,
                    'item' => $t->item?->name,
                    'employee' => $t->employee ? ($t->employee->user?->name ?? $t->employee->email) : null,
                ]),
            'enrollable' => $this->programOptions(activeOnly: true)
                ->reject(fn ($p) => $cards->contains('program_id', $p['id']))->values(),
        ]);
    }

    public function edit(Customer $customer): Response
    {
        $this->authorize('update', $customer);

        return Inertia::render('Customers/Form', [
            'customer' => $customer->only(['id', 'name', 'email', 'phone', 'locale', 'marketing_consent']),
            'programs' => [],
        ]);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): RedirectResponse
    {
        $this->customers->update($customer, $request->validated());

        return redirect()->route('customers.show', $customer)->with('success', __('Customer saved.'));
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        $this->authorize('delete', $customer);
        $this->customers->delete($customer);

        return redirect()->route('customers.index')->with('success', __('Customer removed. Their cards no longer work.'));
    }

    private function cardPayload(LoyaltyCard $card, ?string $logo, ?string $businessName): array
    {
        $program = $card->program;
        $design = CardDesign::fromCard($card);

        return [
            'id' => $card->id,
            'serial' => $card->serial,
            'display_code' => $card->display_code,
            'status' => $card->status->value,
            'stamps_count' => $card->stamps_count,
            'stamps_required' => $program->stamps_required,
            'rewards_available' => $card->rewards_available,
            'lifetime_stamps' => $card->lifetime_stamps,
            'last_stamped_at' => $card->last_stamped_at?->toIso8601String(),
            'created_at' => $card->created_at?->toIso8601String(),
            'program' => ['id' => $program->id, 'name' => $program->name, 'reward_title' => $program->reward_title, 'archived' => $program->trashed()],
            'design' => ['background' => $design->background, 'foreground' => $design->foreground, 'label' => $design->label, 'logoUrl' => $logo, 'businessName' => $businessName],
            'strip_url' => route('img.strip', ['serial' => $card->serial, 'scale' => 2, 'v' => $design->hash()]),
            // The customer's own card page (Task 19 serves it); staff copy and send it.
            'card_url' => url('/c/'.$card->publicToken()),
            'qr_svg' => $card->isActive() ? QrSvg::make($card->qrToken()) : null,
            'rewards' => LoyaltyReward::query()->where('card_id', $card->id)->latest('id')->limit(20)->get()
                ->map(fn (LoyaltyReward $r) => [
                    'id' => $r->id,
                    'title' => $r->title,
                    'status' => $r->status instanceof RewardStatus ? $r->status->value : $r->status,
                    'expires_at' => $r->expires_at?->toIso8601String(),
                    'created_at' => $r->created_at?->toIso8601String(),
                ]),
        ];
    }

    private function programOptions(bool $activeOnly = false)
    {
        return LoyaltyProgram::query()
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->orderBy('id')->get()
            ->map(fn (LoyaltyProgram $p) => ['id' => $p->id, 'name' => $p->name]);
    }
}
