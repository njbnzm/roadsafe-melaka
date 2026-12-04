<?php

namespace App\Support;

use RuntimeException;

/** The Hub API or the laptop database behind it did not answer, or refused the request. */
class HubException extends RuntimeException
{
    public function __construct(public readonly string $source, string $message, public readonly int $status = 0)
    {
        parent::__construct($message);
    }

    /** True when the database refused a write because the key already exists (two people saved at once). */
    public function isDuplicateKey(): bool
    {
        $m = strtolower($this->getMessage());

        return str_contains($m, 'duplicate') || str_contains($m, 'unique') || str_contains($m, 'primary key');
    }
}
