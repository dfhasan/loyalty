<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Customer;
use App\Services\Customers\CustomerRegistrar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CustomerRegistrarTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_customer_with_normalized_contact(): void
    {
        $business = Business::factory()->create(['default_locale' => 'ar']);

        $customer = app(CustomerRegistrar::class)->findOrCreate($business, [
            'name' => 'Sarah Khalid', 'phone' => '+965 9999-1234', 'email' => ' Sarah@Example.COM ',
        ]);

        $this->assertSame('+96599991234', $customer->phone);
        $this->assertSame('sarah@example.com', $customer->email);
        $this->assertSame('ar', $customer->locale, 'defaults to business locale');
        $this->assertSame($business->id, $customer->business_id);
    }

    public function test_customer_dedupes_by_phone_format(): void
    {
        $business = Business::factory()->create();
        $registrar = app(CustomerRegistrar::class);

        $a = $registrar->findOrCreate($business, ['name' => 'A', 'phone' => '+965 9999-1234']);
        $b = $registrar->findOrCreate($business, ['name' => 'A again', 'phone' => '0096599991234']);

        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, Customer::count());
    }

    public function test_dedupes_by_email_case_insensitively(): void
    {
        $business = Business::factory()->create();
        $registrar = app(CustomerRegistrar::class);

        $a = $registrar->findOrCreate($business, ['name' => 'A', 'email' => 'a@x.test']);
        $b = $registrar->findOrCreate($business, ['name' => 'A', 'email' => 'A@X.TEST']);

        $this->assertSame($a->id, $b->id);
    }

    public function test_existing_customer_gains_missing_contact(): void
    {
        $business = Business::factory()->create();
        $registrar = app(CustomerRegistrar::class);

        $a = $registrar->findOrCreate($business, ['name' => 'A', 'phone' => '+96599991234']);
        $registrar->findOrCreate($business, ['name' => 'A', 'phone' => '+96599991234', 'email' => 'a@x.test']);

        $this->assertSame('a@x.test', $a->fresh()->email);
    }

    public function test_same_phone_in_other_business_is_separate(): void
    {
        $registrar = app(CustomerRegistrar::class);

        $registrar->findOrCreate(Business::factory()->create(), ['name' => 'A', 'phone' => '+96599991234']);
        $registrar->findOrCreate(Business::factory()->create(), ['name' => 'A', 'phone' => '+96599991234']);

        $this->assertSame(2, Customer::count());
    }

    public function test_soft_deleted_customer_is_restored_not_duplicated(): void
    {
        $business = Business::factory()->create();
        $registrar = app(CustomerRegistrar::class);

        $a = $registrar->findOrCreate($business, ['name' => 'A', 'phone' => '+96599991234']);
        $a->delete();
        $b = $registrar->findOrCreate($business, ['name' => 'A', 'phone' => '+96599991234']);

        $this->assertSame($a->id, $b->id);
        $this->assertFalse($b->trashed());
    }

    public function test_requires_phone_or_email(): void
    {
        $this->expectException(ValidationException::class);

        app(CustomerRegistrar::class)->findOrCreate(Business::factory()->create(), ['name' => 'Nobody', 'phone' => 'n/a']);
    }
}
