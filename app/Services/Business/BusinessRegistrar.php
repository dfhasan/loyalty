<?php

namespace App\Services\Business;

use App\Enums\BusinessRole;
use App\Models\Business;
use App\Models\Employee;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Branding\ThemePresets;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Self-serve signup: creates the owner user, their business and the owner employee in one transaction.
 */
class BusinessRegistrar
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array{business_name: string, default_locale: string, timezone?: ?string, name: string, email: string, password: string}  $data
     */
    public function register(array $data): User
    {
        return DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
            ]);

            $colors = ThemePresets::get('noir');
            $timezone = $data['timezone'] ?? null;

            $business = Business::create([
                'name' => $data['business_name'],
                'slug' => Business::uniqueSlug($data['business_name']),
                'theme_preset' => 'noir',
                'background_color' => $colors['background'],
                'foreground_color' => $colors['foreground'],
                'label_color' => $colors['label'],
                'default_locale' => $data['default_locale'],
                'timezone' => $timezone && in_array($timezone, timezone_identifiers_list(), true)
                    ? $timezone
                    : config('app.timezone'),
                'contact_email' => $data['email'],
            ]);

            Employee::create([
                'business_id' => $business->id,
                'user_id' => $user->id,
                'email' => $user->email,
                'role' => BusinessRole::Owner,
                'can_scan' => true,
                'accepted_at' => now(),
            ]);

            $this->audit->log('business.registered', $business, [
                'name' => $business->name,
                'owner_email' => $user->email,
            ]);

            return $user;
        });
    }
}
