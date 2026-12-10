<?php

namespace App\Ai;

/** Hasil satu pencarian web lewat OpenRouter. */
final readonly class SearchResult
{
    /** @param list<array{url: string, title: string, snippet: string}> $results */
    public function __construct(
        public array $results,
        public float $cost,
        public int $searches,
    ) {}
}
