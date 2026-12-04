<?php

namespace App\Support\Filters;

use App\Enums\TransactionType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Transaction list filters shared by the admin page, the CSV export and the API.
 * Staff are always limited to their own rows, whatever they ask for (spec §9).
 */
final class TransactionFilter
{
    public static function apply(Builder $query, array $filters, User $user, string $timezone): Builder
    {
        if (! $user->can('view-all-transactions')) {
            $query->where('employee_id', $user->employee?->id ?? 0);
        } elseif (! empty($filters['employee'])) {
            $query->where('employee_id', (int) $filters['employee']);
        }

        if (($type = TransactionType::tryFrom((string) ($filters['type'] ?? ''))) !== null) {
            $query->where('type', $type);
        }
        if (! empty($filters['program'])) {
            $query->whereHas('card', fn (Builder $c) => $c->where('program_id', (int) $filters['program']));
        }
        if (! empty($filters['card'])) {
            $query->where('card_id', (int) $filters['card']);
        }

        // Dates are the business's calendar days, stored as UTC.
        if ($from = self::date($filters['from'] ?? null, $timezone)) {
            $query->where('created_at', '>=', $from->startOfDay()->utc());
        }
        if ($to = self::date($filters['to'] ?? null, $timezone)) {
            $query->where('created_at', '<=', $to->endOfDay()->utc());
        }

        return $query->orderByDesc('created_at')->orderByDesc('id');
    }

    private static function date(?string $value, string $timezone): ?CarbonImmutable
    {
        if (! $value || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $value, $timezone);
        } catch (\Throwable) {
            return null;
        }
    }
}
