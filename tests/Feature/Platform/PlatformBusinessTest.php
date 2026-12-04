<?php

namespace Tests\Feature\Platform;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Employee;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PlatformBusinessTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_platform_admin' => true])->save();

        return $user;
    }

    public function test_non_admin_forbidden(): void
    {
        $owner = Employee::factory()->owner()->create();

        $this->actingAs($owner->user)->get('/platform/businesses')->assertForbidden();
        $this->actingAs($owner->user)->post("/platform/businesses/{$owner->business_id}/suspend")->assertForbidden();
        $this->assertNull($owner->business->fresh()->suspended_at);
    }

    public function test_admin_lists_all_businesses(): void
    {
        Employee::factory()->owner()->create(['business_id' => Business::factory()->create(['name' => 'Salon Noor'])->id]);
        Employee::factory()->owner()->create(['business_id' => Business::factory()->create(['name' => 'Brew Lab'])->id]);

        $this->actingAs($this->admin())->get('/platform/businesses')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Platform/Businesses/Index')
                ->has('businesses.data', 2)
                ->has('businesses.data.0', fn (Assert $b) => $b->hasAll(['id', 'name', 'slug', 'owner', 'customers_count', 'cards_count', 'employees_count', 'created_at', 'suspended_at'])->etc()));

        $this->get('/platform/businesses?search=noor')
            ->assertInertia(fn (Assert $p) => $p->has('businesses.data', 1)->where('businesses.data.0.name', 'Salon Noor'));
    }

    public function test_admin_without_business_lands_on_platform_overview(): void
    {
        $this->actingAs($this->admin())->get('/dashboard')->assertRedirect('/platform/businesses');
    }

    public function test_admin_sees_business_detail(): void
    {
        $owner = Employee::factory()->owner()->create();

        $this->actingAs($this->admin())->get("/platform/businesses/{$owner->business_id}")->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Platform/Businesses/Show')
                ->where('business.id', $owner->business_id)
                ->where('business.owner.email', $owner->user->email)
                ->has('stats'));
    }

    public function test_suspend_and_restore_are_audited_without_business(): void
    {
        $business = Employee::factory()->owner()->create()->business;
        $this->actingAs($this->admin());

        $this->post("/platform/businesses/{$business->id}/suspend")->assertRedirect();
        $this->assertNotNull($business->fresh()->suspended_at);

        $this->post("/platform/businesses/{$business->id}/restore")->assertRedirect();
        $this->assertNull($business->fresh()->suspended_at);

        $logs = AuditLog::withoutGlobalScopes()->whereIn('action', ['business.suspended', 'business.restored'])->get();
        $this->assertCount(2, $logs);
        $this->assertTrue($logs->every(fn ($log) => $log->business_id === null && $log->subject_id === $business->id));
    }

    public function test_suspended_business_cannot_scan(): void
    {
        $business = Business::factory()->create();
        $staff = Employee::factory()->for($business)->staff()->create();
        $program = LoyaltyProgram::factory()->for($business)->create();
        $card = LoyaltyCard::factory()->for($program, 'program')->create();
        $business->forceFill(['suspended_at' => now()])->save();

        Sanctum::actingAs($staff->user);
        $this->postJson('/api/v1/scan/stamp', ['qr_token' => $card->qrToken(), 'idempotency_key' => (string) Str::uuid()])
            ->assertForbidden()->assertJsonPath('error.code', 'business_suspended');

        $this->actingAs($staff->user, 'web')->postJson('/scanner/stamp', ['qr_token' => $card->qrToken(), 'idempotency_key' => (string) Str::uuid()])
            ->assertForbidden()->assertJsonPath('error.code', 'business_suspended');

        $this->get('/dashboard')->assertForbidden()->assertInertia(fn (Assert $p) => $p->component('Errors/BusinessSuspended'));
        $this->assertSame(0, $card->fresh()->stamps_count);
    }

    public function test_suspended_business_takes_no_sign_ups(): void
    {
        $business = Business::factory()->create(['slug' => 'closed-shop']);
        $program = LoyaltyProgram::factory()->for($business)->create();
        $business->forceFill(['suspended_at' => now()])->save();

        $this->get("/join/closed-shop/{$program->id}")->assertInertia(fn (Assert $p) => $p->where('available', false));
        $this->post("/join/closed-shop/{$program->id}", ['name' => 'A', 'phone' => '+96550000000'])->assertStatus(410);
    }
}
