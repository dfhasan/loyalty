<?php

namespace App\Support\Filters;

use App\Support\Cards\DisplayCode;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Customer list filters shared by the admin index and the API:
 * search (name, email, phone in any format, card display code), program, card status.
 */
final class CustomerSearch
{
    public const SORTS = ['name', 'created_at'];

    public static function apply(Builder $query, array $filters): Builder
    {
        $term = trim((string) ($filters['search'] ?? ''));

        if ($term !== '') {
            $like = '%'.$term.'%';
            $phone = PhoneNumber::normalize($term);
            $code = DisplayCode::normalize($term);

            $query->where(function (Builder $q) use ($like, $phone, $code) {
                $q->where('name', 'like', $like)
                    ->orWhere('email', 'like', Str::lower($like));
                if ($phone) {
                    // Stored numbers are normalized; match on the digits so "+965…" and "9999…" both find it.
                    $q->orWhere('phone', 'like', '%'.ltrim($phone, '+').'%');
                }
                if ($code) {
                    $q->orWhereHas('cards', fn (Builder $c) => $c->where('display_code', $code));
                }
            });
        }

        if (! empty($filters['program'])) {
            $query->whereHas('cards', fn (Builder $c) => $c->where('program_id', (int) $filters['program']));
        }
        if (! empty($filters['status'])) {
            $query->whereHas('cards', fn (Builder $c) => $c->where('status', $filters['status']));
        }

        $sort = in_array($filters['sort'] ?? null, self::SORTS, true) ? $filters['sort'] : 'created_at';
        $dir = ($filters['dir'] ?? ($sort === 'name' ? 'asc' : 'desc')) === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($sort, $dir)->orderByDesc('id');
    }
}
