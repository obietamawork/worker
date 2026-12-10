<?php

namespace App\Ai;

use RuntimeException;

/** Proses pencarian AI harus berhenti (API key tidak ada/ditolak, saldo habis). */
final class AiStopException extends RuntimeException
{
    public function __construct(string $message, public readonly float $cost = 0.0)
    {
        parent::__construct($message);
    }
}
