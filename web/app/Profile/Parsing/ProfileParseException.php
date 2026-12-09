<?php

namespace App\Profile\Parsing;

use RuntimeException;

final class ProfileParseException extends RuntimeException
{
    /** @param list<string> $problems */
    public function __construct(private readonly array $problems)
    {
        parent::__construct(implode("\n", $problems));
    }

    /** @return list<string> */
    public function problems(): array
    {
        return $this->problems;
    }
}
