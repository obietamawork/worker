<?php

namespace App\Vacancies\Fetch;

use RuntimeException;

/** Dilempar saat pengalihan (redirect) menuju jaringan lokal atau domain terblokir, sebelum permintaan berikutnya dikirim. */
final class LocalAddressException extends RuntimeException
{
    public function __construct(public readonly string $status)
    {
        parent::__construct($status);
    }
}
