<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCustomerRequest;
use App\Http\Requests\Admin\UpdateCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Services\Customers\CustomerManager;
use App\Support\Filters\CustomerSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class CustomerController extends Controller
{
    public function __construct(private CustomerManager $customers) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Customer::class);

        return CustomerResource::collection(
            CustomerSearch::apply(Customer::query()->with('cards.program'), $request->only(['search', 'program', 'status', 'sort', 'dir']))
                ->paginate(min(100, max(1, $request->integer('per_page', 15))))
                ->withQueryString(),
        );
    }

    /** 201 for a new customer, 200 when the phone/email matched an existing one. */
    public function store(StoreCustomerRequest $request): JsonResponse
    {
        [$customer] = $this->customers->create($request->user()->business(), $request->validated(), $request->program());

        return CustomerResource::make($customer->load('cards.program'))
            ->response()
            ->setStatusCode($customer->wasRecentlyCreated ? 201 : 200);
    }

    public function show(Customer $customer): CustomerResource
    {
        $this->authorize('view', $customer);

        return CustomerResource::make($customer->load('cards.program'));
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): CustomerResource
    {
        $this->customers->update($customer, $request->validated());

        return CustomerResource::make($customer->load('cards.program'));
    }

    public function destroy(Customer $customer): Response
    {
        $this->authorize('delete', $customer);
        $this->customers->delete($customer);

        return response()->noContent();
    }
}
