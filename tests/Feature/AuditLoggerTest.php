<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Employee;
use App\Services\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class AuditLoggerTest extends TestCase
{
    use RefreshDatabase;

    public function test_logs_actor_subject_and_business(): void
    {
        $owner = Employee::factory()->owner()->create();
        $this->actingAs($owner->user);

        $log = app(AuditLogger::class)->log('employee.updated', $owner, ['role' => ['staff', 'owner']]);

        $this->assertSame($owner->user_id, $log->user_id);
        $this->assertSame($owner->business_id, $log->business_id);
        $this->assertSame(Employee::class, $log->subject_type);
        $this->assertSame($owner->id, $log->subject_id);
        $this->assertSame('employee.updated', $log->action);
        $this->assertSame(['role' => ['staff', 'owner']], $log->changes);
        $this->assertNotNull($log->created_at);
    }

    public function test_business_defaults_to_actor_business_when_subject_has_none(): void
    {
        $owner = Employee::factory()->owner()->create();
        $this->actingAs($owner->user);

        $log = app(AuditLogger::class)->log('settings.viewed');

        $this->assertSame($owner->business_id, $log->business_id);
        $this->assertNull($log->subject_type);
    }

    public function test_business_subject_uses_its_own_id(): void
    {
        $business = Business::factory()->create();

        $log = app(AuditLogger::class)->log('business.registered', $business);

        $this->assertSame($business->id, $log->business_id);
        $this->assertNull($log->user_id);
    }

    public function test_redacts_token_keys(): void
    {
        $log = app(AuditLogger::class)->log('card.created', null, [
            'qr_token' => 'abc',
            'name' => 'x',
            'nested' => ['password' => 'p', 'Secret_Key' => 's', 'ok' => 1],
        ], businessId: Business::factory()->create()->id);

        $this->assertSame([
            'qr_token' => '[redacted]',
            'name' => 'x',
            'nested' => ['password' => '[redacted]', 'Secret_Key' => '[redacted]', 'ok' => 1],
        ], $log->fresh()->changes);
    }

    public function test_audit_rows_are_immutable(): void
    {
        $log = app(AuditLogger::class)->log('x.y', null, [], Business::factory()->create()->id);

        $this->expectException(LogicException::class);
        $log->update(['action' => 'tampered']);
    }

    public function test_audit_rows_cannot_be_deleted(): void
    {
        $log = app(AuditLogger::class)->log('x.y', null, [], Business::factory()->create()->id);

        $this->expectException(LogicException::class);
        $log->delete();
    }

    public function test_registration_is_audited(): void
    {
        $this->post('/register', [
            'business_name' => 'Brew Lab', 'default_locale' => 'en', 'name' => 'O',
            'email' => 'o@brew.test', 'password' => 'password', 'password_confirmation' => 'password',
        ]);

        $this->assertDatabaseHas('audit_logs', ['action' => 'business.registered', 'subject_type' => Business::class]);
    }

    public function test_audit_log_is_tenant_scoped(): void
    {
        $a = Employee::factory()->owner()->create();
        $b = Employee::factory()->owner()->create();
        app(AuditLogger::class)->log('a.thing', null, [], $a->business_id);
        app(AuditLogger::class)->log('b.thing', null, [], $b->business_id);

        $this->actingAs($a->user);

        $this->assertSame(['a.thing'], AuditLog::pluck('action')->all());
    }
}
