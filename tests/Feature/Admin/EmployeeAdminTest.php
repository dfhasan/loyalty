<?php

namespace Tests\Feature\Admin;

use App\Enums\BusinessRole;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Employee;
use App\Models\User;
use App\Notifications\EmployeeInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EmployeeAdminTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Employee $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->business = Business::factory()->create(['name' => 'Salon Noor']);
        $this->owner = Employee::factory()->for($this->business)->owner()->create();
    }

    /** Invite through the admin page and return the raw token from the mailed link. */
    private function invite(string $email, string $role = 'staff', bool $canScan = true): string
    {
        Notification::fake();
        $this->actingAs($this->owner->user)
            ->post('/employees', ['email' => $email, 'role' => $role, 'can_scan' => $canScan])
            ->assertRedirect()->assertSessionHasNoErrors();

        $token = null;
        Notification::assertSentTo(new AnonymousNotifiable, EmployeeInvitation::class, function (EmployeeInvitation $n, array $channels, AnonymousNotifiable $to) use ($email, &$token) {
            $token = $n->token;

            return $to->routes['mail'] === strtolower($email);
        });
        auth()->logout();

        return $token;
    }

    public function test_owner_invites_and_invitee_accepts(): void
    {
        $token = $this->invite('Rana@Example.test', 'manager', canScan: false);

        $pending = Employee::withoutGlobalScopes()->where('email', 'rana@example.test')->sole();
        $this->assertNull($pending->user_id);
        $this->assertNotNull($pending->invitation_token_hash);
        $this->assertNotSame($token, $pending->invitation_token_hash); // stored hashed only

        $this->get("/invitations/{$token}")->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Auth/AcceptInvitation')
                ->where('business', 'Salon Noor')->where('email', 'rana@example.test')->where('expired', false));

        $this->post("/invitations/{$token}", ['name' => 'Rana Saleh', 'password' => 'a-long-Passw0rd!', 'password_confirmation' => 'a-long-Passw0rd!'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
        $employee = $pending->fresh();
        $user = User::where('email', 'rana@example.test')->sole();
        $this->assertSame($user->id, $employee->user_id);
        $this->assertNotNull($employee->accepted_at);
        $this->assertNull($employee->invitation_token_hash);
        $this->assertSame(BusinessRole::Manager, $employee->role);
        $this->assertFalse($employee->can_scan);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(AuditLog::where('action', 'employee.invited')->exists());
        $this->assertTrue(AuditLog::where('action', 'employee.joined')->exists());

        // The link is single-use.
        auth()->logout();
        $this->get("/invitations/{$token}")->assertNotFound();
    }

    public function test_expired_invitation_rejected(): void
    {
        $token = $this->invite('late@example.test');
        $this->travel(8)->days();

        $this->get("/invitations/{$token}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('expired', true));
        $this->post("/invitations/{$token}", ['name' => 'Late', 'password' => 'a-long-Passw0rd!', 'password_confirmation' => 'a-long-Passw0rd!'])
            ->assertStatus(410);

        $this->assertGuest();
        $this->assertNull(User::where('email', 'late@example.test')->first());
    }

    public function test_resend_issues_a_fresh_link(): void
    {
        $old = $this->invite('again@example.test');
        $employee = Employee::withoutGlobalScopes()->where('email', 'again@example.test')->sole();

        Notification::fake();
        $this->actingAs($this->owner->user)->post("/employees/{$employee->id}/resend")->assertRedirect();
        Notification::assertSentTimes(EmployeeInvitation::class, 1);
        auth()->logout();

        $this->get("/invitations/{$old}")->assertNotFound();
    }

    public function test_cannot_remove_last_owner(): void
    {
        $this->actingAs($this->owner->user)
            ->put("/employees/{$this->owner->id}", ['role' => 'manager', 'can_scan' => true])
            ->assertSessionHasErrors('role');
        $this->assertSame(BusinessRole::Owner, $this->owner->fresh()->role);

        // A second owner may demote the first, but never delete themselves.
        $second = Employee::factory()->for($this->business)->owner()->create();
        $this->actingAs($second->user)->delete("/employees/{$second->id}")->assertForbidden();
        $this->actingAs($second->user)
            ->put("/employees/{$this->owner->id}", ['role' => 'manager', 'can_scan' => true])
            ->assertSessionHasNoErrors();
        $this->assertSame(BusinessRole::Manager, $this->owner->fresh()->role);

        // Now $second is the last owner: demoting them is refused.
        $this->actingAs($second->user)
            ->put("/employees/{$second->id}", ['role' => 'staff', 'can_scan' => true])
            ->assertSessionHasErrors('role');
    }

    public function test_deactivate_revokes_access_and_tokens(): void
    {
        $staff = Employee::factory()->for($this->business)->staff()->create();
        $staff->user->createToken('scanner');

        $this->actingAs($this->owner->user)->delete("/employees/{$staff->id}")->assertRedirect();

        $this->assertSoftDeleted('employees', ['id' => $staff->id]);
        $this->assertSame(0, $staff->user->tokens()->count());
        $this->assertTrue(AuditLog::where('action', 'employee.deactivated')->exists());
        $this->actingAs($staff->user->fresh())->get('/dashboard')->assertForbidden();
    }

    public function test_manager_cannot_invite(): void
    {
        Notification::fake();
        $manager = Employee::factory()->for($this->business)->manager()->create();

        $this->actingAs($manager->user)->post('/employees', ['email' => 'x@example.test', 'role' => 'staff', 'can_scan' => true])->assertForbidden();
        $this->actingAs($manager->user)->get('/employees')->assertForbidden();
        Notification::assertNothingSent();
    }

    public function test_user_already_in_other_business_cannot_accept(): void
    {
        $elsewhere = Employee::factory()->staff()->create(); // another business
        $token = $this->invite($elsewhere->user->email);

        $this->post("/invitations/{$token}", ['name' => 'Someone', 'password' => 'password', 'password_confirmation' => 'password'])
            ->assertSessionHasErrors('email');

        $pending = Employee::withoutGlobalScopes()->where('business_id', $this->business->id)->where('email', strtolower($elsewhere->user->email))->sole();
        $this->assertNull($pending->user_id);
        $this->assertSame($this->business->id + 0, $pending->business_id);
        $this->assertSame($elsewhere->business_id, $elsewhere->fresh()->business_id);
    }

    public function test_existing_user_without_business_accepts_with_their_password(): void
    {
        $user = User::factory()->create(['email' => 'free@example.test', 'password' => bcrypt('their-own-pass')]);
        $token = $this->invite('free@example.test');

        $this->post("/invitations/{$token}", ['name' => 'Ignored', 'password' => 'wrong-pass', 'password_confirmation' => 'wrong-pass'])
            ->assertSessionHasErrors('password');
        $this->post("/invitations/{$token}", ['name' => 'Ignored', 'password' => 'their-own-pass', 'password_confirmation' => 'their-own-pass'])
            ->assertRedirect(route('dashboard'));

        $this->assertSame($user->id, Employee::withoutGlobalScopes()->where('email', 'free@example.test')->sole()->user_id);
    }

    public function test_index_shows_activity(): void
    {
        $this->actingAs($this->owner->user)->get('/employees')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Employees/Index')
                ->has('employees', 1)
                ->where('employees.0.scans_30d', 0)
                ->where('employees.0.is_self', true));
    }
}
