<?php

namespace App\Services\Business;

use App\Enums\BusinessRole;
use App\Models\Business;
use App\Models\Employee;
use App\Models\User;
use App\Notifications\EmployeeInvitation;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Team invitations (spec §9). The raw token only ever exists in the mailed link; the database
 * keeps its sha256. Links are single-use and expire after 7 days.
 */
class EmployeeInviter
{
    public const VALID_DAYS = 7;

    public function __construct(private AuditLogger $audit) {}

    public function invite(Business $business, string $email, BusinessRole $role, bool $canScan): Employee
    {
        $email = Str::lower(trim($email));

        $existing = Employee::withoutGlobalScope('business')->withTrashed()
            ->where('business_id', $business->id)->where('email', $email)->first();

        if ($existing && ! $existing->trashed() && $existing->accepted_at) {
            throw ValidationException::withMessages(['email' => __('This person is already on your team.')]);
        }

        $token = Str::random(64);
        $employee = $existing ?? new Employee(['business_id' => $business->id, 'email' => $email]);
        if ($employee->trashed()) {
            $employee->restore();
        }
        $employee->forceFill([
            'user_id' => null,
            'role' => $role,
            'can_scan' => $canScan,
            'invitation_token_hash' => self::hash($token),
            'invited_at' => now(),
            'accepted_at' => null,
            'last_active_at' => null,
        ])->save();

        $this->audit->log('employee.invited', $employee, ['email' => $email, 'role' => $role->value, 'can_scan' => $canScan], $business->id);
        $this->send($business, $employee, $token);

        return $employee;
    }

    /** New link; the previous one stops working. */
    public function resend(Employee $employee): void
    {
        abort_if($employee->accepted_at !== null, 422);

        $token = Str::random(64);
        $employee->forceFill(['invitation_token_hash' => self::hash($token), 'invited_at' => now()])->save();
        $this->audit->log('employee.invitation_resent', $employee, ['email' => $employee->email]);
        $this->send($employee->business()->firstOrFail(), $employee, $token);
    }

    /** Pending invitation for a raw token, or null. Expired ones are returned; check isExpired(). */
    public function find(string $token): ?Employee
    {
        return Employee::withoutGlobalScope('business')
            ->where('invitation_token_hash', self::hash($token))
            ->whereNull('accepted_at')
            ->first();
    }

    public static function isExpired(Employee $employee): bool
    {
        return ! $employee->invited_at || $employee->invited_at->lt(now()->subDays(self::VALID_DAYS));
    }

    /**
     * Links the invitation to a user: a new account, or an existing one that proves its password.
     * One business per user (spec §5): an email already working elsewhere is refused.
     */
    public function accept(Employee $employee, string $name, string $password): User
    {
        return DB::transaction(function () use ($employee, $name, $password) {
            $employee = Employee::withoutGlobalScope('business')->lockForUpdate()->findOrFail($employee->id);
            if ($employee->accepted_at) {
                abort(404);
            }

            $user = User::where('email', $employee->email)->first();

            if ($user && $user->employee()->exists()) {
                throw ValidationException::withMessages(['email' => __('This email already belongs to another business. Ask the owner to use a different email.')]);
            }
            if ($user && ! Hash::check($password, $user->password)) {
                throw ValidationException::withMessages(['password' => __('You already have an account with this email. Enter its password to join.')]);
            }

            $user ??= User::create(['name' => trim($name), 'email' => $employee->email, 'password' => $password]);
            if (! $user->email_verified_at) {
                // Following the mailed link proves the address.
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            $employee->forceFill([
                'user_id' => $user->id,
                'accepted_at' => now(),
                'invitation_token_hash' => null,
            ])->save();

            Auth::login($user);
            $this->audit->log('employee.joined', $employee, ['user_id' => $user->id], $employee->business_id);

            return $user;
        });
    }

    private function send(Business $business, Employee $employee, string $token): void
    {
        Notification::route('mail', $employee->email)->notify(new EmployeeInvitation(
            $business->name,
            $token,
            $employee->role,
            $business->default_locale ?: 'en',
            Auth::user()?->name,
        ));
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
