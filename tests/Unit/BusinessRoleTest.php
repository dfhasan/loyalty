<?php

namespace Tests\Unit;

use App\Enums\BusinessRole;
use App\Support\Branding\ThemePresets;
use PHPUnit\Framework\TestCase;

class BusinessRoleTest extends TestCase
{
    public function test_capability_matrix(): void
    {
        $expected = [
            //                     employees branding programs customers allTx  audit  scan
            'owner' => [true,     true,    true,    true,     true,  true,  true],
            'manager' => [false,    false,   true,    true,     true,  false, true],
            'staff' => [false,    false,   false,   false,    false, false, true],
        ];

        foreach ($expected as $role => $caps) {
            $r = BusinessRole::from($role);
            $this->assertSame($caps, [
                $r->canManageEmployees(),
                $r->canManageBranding(),
                $r->canManagePrograms(),
                $r->canManageCustomers(),
                $r->canViewAllTransactions(),
                $r->canViewAudit(),
                $r->canScan(),
            ], "Capabilities for {$role}");
        }
    }

    public function test_presets_are_valid_hex(): void
    {
        $presets = ThemePresets::all();

        $this->assertSame(['noir', 'rose', 'sage', 'ocean', 'sand', 'plum'], array_keys($presets));
        foreach ($presets as $name => $colors) {
            foreach (['background', 'foreground', 'label'] as $key) {
                $this->assertMatchesRegularExpression('/^#[0-9A-F]{6}$/i', $colors[$key], "{$name}.{$key}");
            }
        }
    }
}
