<?php

namespace App\Vacancies\Fetch;

use Closure;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\UriInterface;

/**
 * Satu-satunya pintu untuk membuka halaman lowongan (rancangan Plan 4 5.2):
 * daftar blokir, alamat jaringan lokal/privat (juga di setiap pengalihan), robots.txt, user-agent jujur,
 * batas waktu dan ukuran, serta jeda 1 detik per domain.
 */
final class PageFetcher
{
    public const USER_AGENT = 'AsistenLamaran/1.0 (alat pribadi)';

    private const MAX_BYTES = 2_000_000;

    private const DELAY_SECONDS = 1.0;

    private Closure $sleep;

    private Closure $resolve;

    /** @var array<string, bool> host → apakah menuju jaringan lokal/privat */
    private array $local = [];

    /** @var array<string, ?RobotsTxt> robots.txt per host; null berarti tidak ada aturan (semua boleh). */
    private array $robots = [];

    /** @var array<string, float> waktu permintaan halaman terakhir per host */
    private array $lastPageRequest = [];

    /**
     * @param  ?Closure(int): void  $sleep  menerima mikrodetik; test menggantinya supaya tidak benar-benar menunggu
     * @param  ?Closure(string): list<string>  $resolve  nama host → IP; test menggantinya supaya tidak memakai DNS
     */
    public function __construct(?Closure $sleep = null, ?Closure $resolve = null)
    {
        $this->sleep = $sleep ?? fn (int $microseconds) => usleep($microseconds);
        $this->resolve = $resolve ?? PrivateNetwork::resolve(...);
    }

    /** @param list<string> $blockedDomains */
    public function fetch(string $url, array $blockedDomains): FetchResult
    {
        if (DomainBlocklist::blocks($url, $blockedDomains)) {
            return new FetchResult(FetchResult::BLOCKED, null, null, 'Domain ini ada di daftar blokir.');
        }

        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');

        if ($this->isLocal($host)) {
            return $this->local();
        }
        $origin = ($parts['scheme'] ?? 'https').'://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '');
        $path = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');

        $robots = $this->robotsFor($host, $origin);
        if ($robots !== null && ! $robots->allows($path === '' ? '/' : $path)) {
            return new FetchResult(FetchResult::ROBOTS, null, null, 'robots.txt situs ini melarang halaman ini dibaca otomatis.');
        }

        $this->waitForHost($host);

        try {
            $response = $this->request($url, $blockedDomains);
        } catch (LocalAddressException $e) {
            return $e->status === FetchResult::BLOCKED
                ? new FetchResult(FetchResult::BLOCKED, null, null, 'Halaman ini mengalihkan ke domain di daftar blokir.')
                : $this->local();
        } catch (ConnectionException|TransferException) {
            return $this->failed();
        } finally {
            $this->lastPageRequest[$host] = microtime(true);
        }

        if (! $response->successful()) {
            return new FetchResult(FetchResult::HTTP, null, $response->status(), "Situs menjawab HTTP {$response->status()}.");
        }

        $type = strtolower($response->header('Content-Type'));
        if ($type !== '' && ! str_contains($type, 'text/html') && ! str_contains($type, 'application/xhtml+xml')) {
            return new FetchResult(FetchResult::NOT_HTML, null, $response->status(), 'Bukan halaman web (HTML).');
        }

        $body = $response->body();
        if (strlen($body) > self::MAX_BYTES) {
            return new FetchResult(FetchResult::TOO_BIG, null, $response->status(), 'Halaman lebih dari 2 MB.');
        }

        return new FetchResult(FetchResult::OK, $this->toUtf8($body, $type), $response->status(), 'Halaman terbaca.');
    }

    private function robotsFor(string $host, string $origin): ?RobotsTxt
    {
        if (array_key_exists($host, $this->robots)) {
            return $this->robots[$host];
        }

        try {
            $response = $this->request($origin.'/robots.txt', []);
            $robots = $response->successful() ? RobotsTxt::fromText($response->body()) : null;
        } catch (ConnectionException|TransferException|LocalAddressException) {
            // robots.txt yang tidak bisa diambil tidak melarang apa pun; halamannya sendiri tetap diperiksa saat diambil.
            $robots = null;
        }

        return $this->robots[$host] = $robots;
    }

    /** @param list<string> $blockedDomains */
    private function request(string $url, array $blockedDomains): Response
    {
        $checkRedirect = function ($request, $response, UriInterface $next) use ($blockedDomains): void {
            if ($this->isLocal(strtolower($next->getHost()))) {
                throw new LocalAddressException(FetchResult::LOCAL);
            }
            if (DomainBlocklist::blocks((string) $next, $blockedDomains)) {
                throw new LocalAddressException(FetchResult::BLOCKED);
            }
        };

        return Http::withUserAgent(self::USER_AGENT)
            ->timeout(15)
            ->withOptions(['allow_redirects' => ['max' => 5, 'protocols' => ['http', 'https'], 'on_redirect' => $checkRedirect]])
            ->get($url);
    }

    private function isLocal(string $host): bool
    {
        return $this->local[$host] ??= PrivateNetwork::isLocal($host, $this->resolve);
    }

    private function local(): FetchResult
    {
        return new FetchResult(FetchResult::LOCAL, null, null, 'Alamat ini menuju jaringan lokal atau privat, jadi tidak dibuka.');
    }

    private function waitForHost(string $host): void
    {
        if (! isset($this->lastPageRequest[$host])) {
            return;
        }

        $elapsed = microtime(true) - $this->lastPageRequest[$host];
        if ($elapsed < self::DELAY_SECONDS) {
            ($this->sleep)(max(1, (int) round((self::DELAY_SECONDS - $elapsed) * 1_000_000)));
        }
    }

    private function failed(): FetchResult
    {
        return new FetchResult(FetchResult::FAILED, null, null, 'Tidak bisa terhubung ke situs (waktu habis atau koneksi gagal).');
    }

    /** Halaman berbahasa Indonesia lama sering memakai windows-1252/iso-8859-1; simpan selalu sebagai UTF-8. */
    private function toUtf8(string $body, string $contentType): string
    {
        $charset = null;
        if (preg_match('/charset=["\']?([\w-]+)/i', $contentType, $m)) {
            $charset = $m[1];
        } elseif (preg_match('/<meta[^>]+charset=["\']?([\w-]+)/i', substr($body, 0, 4096), $m)) {
            $charset = $m[1];
        }

        $known = array_map('strtolower', mb_list_encodings());
        if ($charset !== null && strtolower($charset) !== 'utf-8' && in_array(strtolower($charset), $known, true)) {
            $body = mb_convert_encoding($body, 'UTF-8', $charset);
        } elseif (! mb_check_encoding($body, 'UTF-8')) {
            $body = mb_convert_encoding($body, 'UTF-8', 'Windows-1252');
        }

        return mb_scrub($body, 'UTF-8');
    }
}
