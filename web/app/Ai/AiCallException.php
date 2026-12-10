<?php

namespace App\Ai;

use RuntimeException;

/** Satu panggilan pencarian AI gagal; proses lanjut ke kata kunci berikutnya. */
final class AiCallException extends RuntimeException
{
    public function __construct(string $message, public readonly float $cost = 0.0)
    {
        parent::__construct($message);
    }
}
