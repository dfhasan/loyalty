<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\Business;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Explicit audit trail, called from services and listeners (not model observers)
 * so the actor and intent are deliberate. Actions are named `noun.verb`.
 */
class AuditLogger
{
    private const SENSITIVE = '/token|password|secret/i';

    public function log(string $action, ?Model $subject = null, array $changes = [], ?int $businessId = null): AuditLog
    {
        return $this->write($action, $subject, $changes, $businessId ?? $this->businessFor($subject));
    }

    /** Platform-admin actions: recorded outside any business, so they never show in a business's own log. */
    public function logPlatform(string $action, ?Model $subject = null, array $changes = []): AuditLog
    {
        return $this->write($action, $subject, $changes, null);
    }

    private function write(string $action, ?Model $subject, array $changes, ?int $businessId): AuditLog
    {
        $request = app()->bound('request') && ! app()->runningInConsole() ? request() : null;

        return AuditLog::create([
            'business_id' => $businessId,
            'user_id' => Auth::id(),
            'action' => $action,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'changes' => $changes ? $this->redact($changes) : null,
            'ip' => $request?->ip(),
            'user_agent' => $request ? Str::limit((string) $request->userAgent(), 250, '') : null,
        ]);
    }

    private function businessFor(?Model $subject): ?int
    {
        if ($subject instanceof Business) {
            return $subject->getKey();
        }

        return $subject?->getAttribute('business_id') ?? Auth::user()?->currentBusinessId();
    }

    private function redact(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match(self::SENSITIVE, $key)) {
                $data[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $data[$key] = $this->redact($value);
            }
        }

        return $data;
    }
}
