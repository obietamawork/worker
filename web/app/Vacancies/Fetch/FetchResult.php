<?php

namespace App\Vacancies\Fetch;

/**
 * Hasil membuka satu halaman. $html selalu UTF-8 dan hanya terisi kalau status OK.
 */
final readonly class FetchResult
{
    public const OK = 'ok';

    public const BLOCKED = 'diblokir';

    public const ROBOTS = 'robots';

    public const HTTP = 'http';

    public const NOT_HTML = 'bukan_html';

    public const TOO_BIG = 'terlalu_besar';

    public const FAILED = 'gagal';

    public const LOCAL = 'lokal';

    public function __construct(
        public string $status,
        public ?string $html,
        public ?int $httpStatus,
        public string $message,
    ) {}

    public function ok(): bool
    {
        return $this->status === self::OK;
    }
}
