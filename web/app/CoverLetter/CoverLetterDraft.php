<?php

namespace App\CoverLetter;

final readonly class CoverLetterDraft
{
    /** @param list<string> $warnings */
    public function __construct(
        public string $text,
        public RoleCode $paragraph,
        public array $warnings,
        public string $filename,
    ) {}
}
