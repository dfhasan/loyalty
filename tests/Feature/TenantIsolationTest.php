<?php

namespace Tests\Feature;

use App\Enums\BusinessRole;
use App\Models\Business;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_scope_hides_other_business_rows(): void
    {
        $a = Business::factory()->create();
        $b = Business::factory()->create();
        $ownerA = Employee::factory()->for($a)->owner()->create();
        Employee::factory()->for($a)->count(2)->create();
        Employee::factory()->for($b)->count(3)->create();

        $this->actingAs($ownerA->user);

        $this->assertSame(3, Employee::count());
        $this->assertTrue(Employee::all()->every(fn ($e) => $e->business_id === $a->id));
    }

    public function test_user_without_employee_sees_nothing(): void
    {
        Employee::factory()->count(2)->create();

        $this->actingAs(User::factory()->create());

        $this->assertSame(0, Employee::count());
    }

    public function test_creating_stamps_business_id(): void
    {
        $owner = Employee::factory()->owner()->create();
        $this->actingAs($owner->user);

        $employee = Employee::create(['email' => 'new@x.test', 'role' => BusinessRole::Staff, 'can_scan' => true]);

        $this->assertSame($owner->business_id, $employee->business_id);
    }

    public function test_guest_queries_are_not_scoped(): void
    {
        Employee::factory()->count(2)->create();

        $this->assertSame(2, Employee::count());
    }

    public function test_staff_cannot_manage_employees(): void
    {
        $staff = Employee::factory()->staff()->create();

        $this->assertTrue(Gate::forUser($staff->user)->denies('manage-employees'));
        $this->assertTrue(Gate::forUser($staff->user)->allows('scan'));
    }

    public function test_staff_without_can_scan_cannot_scan(): void
    {
        $staff = Employee::factory()->staff()->create(['can_scan' => false]);

        $this->assertTrue(Gate::forUser($staff->user)->denies('scan'));
    }

    public function test_user_without_business_is_blocked_from_dashboard(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/dashboard')
            ->assertForbidden();
    }

    public function test_employee_reaches_dashboard_and_gets_abilities(): void
    {
        $owner = Employee::factory()->owner()->create();

        $this->actingAs($owner->user)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('auth.business.id', $owner->business_id)
                ->where('auth.abilities.manageEmployees', true)
                ->where('auth.abilities.platformAdmin', false));
    }

    public function test_platform_admin_without_business_reaches_dashboard(): void
    {
        $admin = User::factory()->create(['is_platform_admin' => true]);

        // Not blocked by EnsureEmployee; with no business of their own they go to the platform overview.
        $this->actingAs($admin)->get('/dashboard')->assertRedirect(route('platform.businesses.index'));
        $this->get(route('platform.businesses.index'))->assertOk();
    }

    public function test_last_active_at_is_tracked(): void
    {
        $owner = Employee::factory()->owner()->create(['last_active_at' => null]);

        $this->actingAs($owner->user)->get('/dashboard');

        $this->assertNotNull($owner->fresh()->last_active_at);
    }
}
