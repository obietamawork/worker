<?php

namespace App\Ai;

/** Isi JSON dari satu jawaban model beserta biayanya (US$). */
final readonly class JsonReply
{
    /** @param array<string, mixed> $data */
    public function __construct(
        public array $data,
        public float $cost,
    ) {}
}
