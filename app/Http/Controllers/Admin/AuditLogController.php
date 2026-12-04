<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Owner-only, read-only view of the business's audit trail. */
class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->only(['action', 'from', 'to']);

        $logs = AuditLog::query()
            ->where('business_id', $request->user()->currentBusinessId())
            ->when($filters['action'] ?? null, fn ($q, $action) => $q->where('action', 'like', Str::before($action, '.').'%'))
            ->when($this->date($filters['from'] ?? null), fn ($q, $d) => $q->where('created_at', '>=', $d.' 00:00:00'))
            ->when($this->date($filters['to'] ?? null), fn ($q, $d) => $q->where('created_at', '<=', $d.' 23:59:59'))
            ->with('user:id,name,email')
            ->latest('id')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'actor' => $log->user?->name ?? $log->user?->email,
                'subject' => $log->subject_type ? class_basename($log->subject_type).' #'.$log->subject_id : null,
                'changes' => $log->changes,
                'ip' => $log->ip,
                'created_at' => $log->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Audit/Index', [
            'logs' => $logs,
            'filters' => (object) $filters,
            'groups' => AuditLog::query()->where('business_id', $request->user()->currentBusinessId())
                ->selectRaw('DISTINCT action')->pluck('action')
                ->map(fn ($a) => Str::before($a, '.'))->unique()->sort()->values(),
        ]);
    }

    private function date(?string $value): ?string
    {
        return $value && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }
}
