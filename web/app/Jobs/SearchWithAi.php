<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use LogicException;

class SearchWithAi implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $runId) {}

    public function handle(): void
    {
        throw new LogicException('Belum dibuat');
    }
}
