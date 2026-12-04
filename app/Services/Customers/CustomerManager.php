<?php

namespace App\Services\Customers;

use App\Jobs\SyncWalletPasses;
use App\Models\Business;
use App\Models\Customer;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Services\Audit\AuditLogger;
use App\Services\Cards\CardIssuer;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Staff-side customer lifecycle shared by the admin pages and the API. */
class CustomerManager
{
    public function __construct(
        private CustomerRegistrar $registrar,
        private CardIssuer $issuer,
        private AuditLogger $audit,
    ) {}

    /**
     * Finds or creates the customer (deduped on phone/email) and optionally enrolls them.
     *
     * @return array{0: Customer, 1: ?LoyaltyCard}
     */
    public function create(Business $business, array $data, ?LoyaltyProgram $program = null): array
    {
        return DB::transaction(function () use ($business, $data, $program) {
            $customer = $this->registrar->findOrCreate($business, $data);
            if ($customer->wasRecentlyCreated) {
                $this->audit->log('customer.created', $customer, ['name' => $customer->name, 'source' => 'staff']);
            }

            $card = null;
            if ($program) {
                $card = $this->issuer->issue($customer, $program);
                if ($card->wasRecentlyCreated) {
                    $this->audit->log('card.issued', $card, ['program_id' => $program->id, 'customer_id' => $customer->id]);
                }
            }

            return [$customer, $card];
        });
    }

    public function update(Customer $customer, array $data): void
    {
        $customer->fill([
            'name' => trim($data['name']),
            'email' => filled($data['email'] ?? null) ? Str::lower(trim($data['email'])) : null,
            'phone' => PhoneNumber::normalize($data['phone'] ?? null),
            'locale' => $data['locale'] ?? $customer->locale,
            'marketing_consent' => (bool) ($data['marketing_consent'] ?? $customer->marketing_consent),
        ]);
        $changes = $customer->getDirty();
        $customer->save();

        if ($changes) {
            $this->audit->log('customer.updated', $customer, $changes);
        }
    }

    /** Soft-deletes the customer and their cards; wallet passes are voided by the follow-up sync. */
    public function delete(Customer $customer): void
    {
        $cardIds = DB::transaction(function () use ($customer) {
            $ids = $customer->cards()->pluck('id')->all();
            $customer->cards()->delete();
            $customer->delete();
            $this->audit->log('customer.deleted', $customer, ['cards' => count($ids)]);

            return $ids;
        });

        foreach ($cardIds as $id) {
            SyncWalletPasses::dispatch($id);
        }
    }
}
