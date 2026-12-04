<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Branding or program presentation changed: every wallet pass of the program (or of the whole
 * business when $programId is null) must be refreshed.
 */
class CardDesignChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $businessId, public ?int $programId = null) {}
}
