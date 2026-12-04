<?php

namespace App\Exceptions\Loyalty;

use RuntimeException;

/**
 * Domain errors with a stable machine code; rendered as
 * { "error": { "code", "message", ...context } } by the exception handler.
 */
abstract class LoyaltyException extends RuntimeException
{
    public function __construct(protected array $context = [])
    {
        parent::__construct($this->errorCode());
    }

    abstract public function errorCode(): string;

    abstract public function status(): int;

    public function context(): array
    {
        return $this->context;
    }

    /** Translated, user-facing message. Keys live in lang/*.json as "errors.<code>". */
    public function userMessage(): string
    {
        return __("errors.{$this->errorCode()}", $this->messageReplacements());
    }

    protected function messageReplacements(): array
    {
        return [];
    }
}
