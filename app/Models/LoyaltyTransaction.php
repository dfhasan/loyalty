<?php

namespace App\Models;

use App\Enums\TransactionType;
use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Append-only ledger row. Corrections are new `adjustment`/`void` rows, never edits. */
class LoyaltyTransaction extends Model
{
    use BelongsToBusiness;

    public const UPDATED_AT = null;

    protected $fillable = [
        'business_id', 'card_id', 'employee_id', 'type', 'quantity', 'program_item_id',
        'idempotency_key', 'ip', 'user_agent', 'note',
    ];

    protected function casts(): array
    {
        return [
            'type' => TransactionType::class,
            'quantity' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Loyalty transactions are immutable.'));
        static::deleting(fn () => throw new LogicException('Loyalty transactions cannot be deleted.'));
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(LoyaltyCard::class, 'card_id')->withoutGlobalScope('business')->withTrashed();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope('business')->withTrashed();
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(LoyaltyProgramItem::class, 'program_item_id')->withoutGlobalScope('business');
    }
}
