<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BusinessRole;
use App\Enums\TransactionType;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\LoyaltyTransaction;
use App\Services\Audit\AuditLogger;
use App\Services\Business\EmployeeInviter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Owner-only team management: invitations, roles, scanner access, deactivation, activity. */
class EmployeeController extends Controller
{
    public function __construct(private EmployeeInviter $inviter, private AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Employee::class);

        $scans = LoyaltyTransaction::query()
            ->where('type', TransactionType::Stamp)
            ->where('created_at', '>=', now()->subDays(30))
            ->whereNotNull('employee_id')
            ->groupBy('employee_id')
            ->selectRaw('employee_id, count(*) as total')
            ->pluck('total', 'employee_id');

        $employees = Employee::query()->with('user:id,name,email')
            ->orderByRaw("case role when 'owner' then 0 when 'manager' then 1 else 2 end")
            ->orderBy('id')
            ->get()
            ->map(fn (Employee $e) => [
                'id' => $e->id,
                'name' => $e->user?->name,
                'email' => $e->email,
                'role' => $e->role->value,
                'can_scan' => $e->can_scan,
                'status' => $e->accepted_at ? 'active' : (EmployeeInviter::isExpired($e) ? 'expired' : 'invited'),
                'invited_at' => $e->invited_at?->toIso8601String(),
                'last_active_at' => $e->last_active_at?->toIso8601String(),
                'scans_30d' => (int) ($scans[$e->id] ?? 0),
                'is_self' => $e->user_id === $request->user()->id,
            ]);

        return Inertia::render('Employees/Index', [
            'employees' => $employees,
            'roles' => array_map(fn (BusinessRole $r) => ['value' => $r->value, 'label' => $r->label()], BusinessRole::cases()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Employee::class);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'role' => ['required', Rule::enum(BusinessRole::class)],
            'can_scan' => ['required', 'boolean'],
        ]);

        $employee = $this->inviter->invite($request->user()->business(), $data['email'], BusinessRole::from($data['role']), (bool) $data['can_scan']);

        return back()->with('success', __('Invitation sent to :email.', ['email' => $employee->email]));
    }

    public function resend(Employee $employee): RedirectResponse
    {
        $this->authorize('update', $employee);
        $this->inviter->resend($employee);

        return back()->with('success', __('A new invitation link was sent.'));
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorize('update', $employee);
        $data = $request->validate([
            'role' => ['required', Rule::enum(BusinessRole::class)],
            'can_scan' => ['required', 'boolean'],
        ]);
        $role = BusinessRole::from($data['role']);

        DB::transaction(function () use ($employee, $role, $data) {
            if ($employee->role === BusinessRole::Owner && $role !== BusinessRole::Owner) {
                $this->guardLastOwner($employee, 'role');
            }

            $employee->fill(['role' => $role, 'can_scan' => (bool) $data['can_scan']]);
            $changes = $employee->getDirty();
            $employee->save();

            if ($changes) {
                $this->audit->log('employee.updated', $employee, array_map(fn ($v) => $v instanceof BusinessRole ? $v->value : $v, $changes));
            }
        });

        return back()->with('success', __('Team member updated.'));
    }

    /** Deactivate (or cancel a pending invitation). Signs them out of the scanner app too. */
    public function destroy(Employee $employee): RedirectResponse
    {
        $this->authorize('delete', $employee);

        DB::transaction(function () use ($employee) {
            if ($employee->role === BusinessRole::Owner) {
                $this->guardLastOwner($employee, 'employee');
            }
            $employee->forceFill(['invitation_token_hash' => null])->save();
            $employee->delete();
            $employee->user?->tokens()->delete();
            $this->audit->log($employee->accepted_at ? 'employee.deactivated' : 'employee.invitation_cancelled', $employee, ['email' => $employee->email]);
        });

        return back()->with('success', $employee->accepted_at ? __('Team member removed. They can no longer sign in to your business.') : __('Invitation cancelled.'));
    }

    /** A business always keeps at least one active owner. Locks the owner rows to serialise concurrent demotions. */
    private function guardLastOwner(Employee $employee, string $field): void
    {
        $owners = Employee::query()->where('role', BusinessRole::Owner)->whereNotNull('accepted_at')->lockForUpdate()->pluck('id');

        if ($owners->reject(fn ($id) => $id === $employee->id)->isEmpty()) {
            throw ValidationException::withMessages([$field => __('Every business needs at least one owner. Make someone else an owner first.')]);
        }
    }
}
