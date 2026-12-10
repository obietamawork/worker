<?php

namespace Tests\Feature\Vacancies;

use App\Settings\AiSettings;
use App\Vacancies\Fetch\FetchResult;
use App\Vacancies\Fetch\PageFetcher;
use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PageFetcherTest extends TestCase
{
    /** @var list<int> */
    private array $sleeps = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    /** @param  ?Closure(string): list<string>  $resolve */
    private function fetcher(?Closure $resolve = null): PageFetcher
    {
        return new PageFetcher(function (int $microseconds) {
            $this->sleeps[] = $microseconds;
        }, $resolve ?? fn (string $host) => ['93.184.216.34']);
    }

    private function html(string $body = '<html><body><h1>Lowongan</h1></body></html>', string $type = 'text/html; charset=utf-8')
    {
        return Http::response($body, 200, ['Content-Type' => $type]);
    }

    public function test_halaman_html_terbaca_dengan_user_agent_jujur(): void
    {
        Http::fake([
            'career.contoh.test/robots.txt' => Http::response('', 404),
            'career.contoh.test/*' => $this->html(),
        ]);

        $result = $this->fetcher()->fetch('https://career.contoh.test/jobs/1', AiSettings::DEFAULT_BLOCKED);

        $this->assertTrue($result->ok());
        $this->assertSame(FetchResult::OK, $result->status);
        $this->assertStringContainsString('Lowongan', $result->html);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://career.contoh.test/jobs/1'
            && $request->header('User-Agent')[0] === 'AsistenLamaran/1.0 (alat pribadi)');
    }

    public function test_domain_terblokir_tidak_pernah_diminta(): void
    {
        Http::fake();

        $result = $this->fetcher()->fetch('https://id.indeed.com/x', AiSettings::DEFAULT_BLOCKED);

        $this->assertSame(FetchResult::BLOCKED, $result->status);
        $this->assertSame('Domain ini ada di daftar blokir.', $result->message);
        Http::assertNothingSent();
    }

    public function test_robots_melarang(): void
    {
        Http::fake([
            'career.contoh.test/robots.txt' => Http::response("User-agent: *\nDisallow: /jobs\n", 200, ['Content-Type' => 'text/plain']),
            'career.contoh.test/*' => $this->html(),
        ]);

        $result = $this->fetcher()->fetch('https://career.contoh.test/jobs/1', []);

        $this->assertSame(FetchResult::ROBOTS, $result->status);
        $this->assertSame('robots.txt situs ini melarang halaman ini dibaca otomatis.', $result->message);
        Http::assertNotSent(fn (Request $request) => $request->url() === 'https://career.contoh.test/jobs/1');
    }

    public function test_robots_404_berarti_boleh(): void
    {
        Http::fake([
            'career.contoh.test/robots.txt' => Http::response('Not found', 404),
            'career.contoh.test/*' => $this->html(),
        ]);

        $this->assertTrue($this->fetcher()->fetch('https://career.contoh.test/jobs/1', [])->ok());
    }

    public function test_robots_diambil_sekali_per_domain(): void
    {
        Http::fake([
            'career.contoh.test/robots.txt' => Http::response("User-agent: *\nDisallow: /admin\n", 200),
            'career.contoh.test/*' => $this->html(),
        ]);

        $fetcher = $this->fetcher();
        $fetcher->fetch('https://career.contoh.test/jobs/1', []);
        $fetcher->fetch('https://career.contoh.test/jobs/2', []);

        Http::assertSentCount(3);
        $this->assertCount(1, Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/robots.txt')));
    }

    public function test_jeda_satu_detik_untuk_domain_sama(): void
    {
        Http::fake([
            '*/robots.txt' => Http::response('', 404),
            '*' => $this->html(),
        ]);

        $fetcher = $this->fetcher();
        $fetcher->fetch('https://career.contoh.test/jobs/1', []);
        $fetcher->fetch('https://lain.contoh.test/jobs/1', []);
        $this->assertSame([], $this->sleeps);

        $fetcher->fetch('https://career.contoh.test/jobs/2', []);
        $this->assertCount(1, $this->sleeps);
        $this->assertGreaterThan(0, $this->sleeps[0]);
        $this->assertLessThanOrEqual(1_000_000, $this->sleeps[0]);
    }

    public function test_403(): void
    {
        Http::fake([
            'career.contoh.test/robots.txt' => Http::response('', 404),
            'career.contoh.test/*' => Http::response('Forbidden', 403, ['Content-Type' => 'text/html']),
        ]);

        $result = $this->fetcher()->fetch('https://career.contoh.test/jobs/1', []);

        $this->assertSame(FetchResult::HTTP, $result->status);
        $this->assertSame(403, $result->httpStatus);
        $this->assertSame('Situs menjawab HTTP 403.', $result->message);
        $this->assertNull($result->html);
    }

    public function test_bukan_html(): void
    {
        Http::fake([
            'career.contoh.test/robots.txt' => Http::response('', 404),
            'career.contoh.test/*' => Http::response('%PDF-1.7', 200, ['Content-Type' => 'application/pdf']),
        ]);

        $result = $this->fetcher()->fetch('https://career.contoh.test/jobs/1.pdf', []);

        $this->assertSame(FetchResult::NOT_HTML, $result->status);
        $this->assertSame('Bukan halaman web (HTML).', $result->message);
    }

    public function test_terlalu_besar(): void
    {
        Http::fake([
            'career.contoh.test/robots.txt' => Http::response('', 404),
            'career.contoh.test/*' => $this->html(str_repeat('a', 2_000_001)),
        ]);

        $result = $this->fetcher()->fetch('https://career.contoh.test/jobs/1', []);

        $this->assertSame(FetchResult::TOO_BIG, $result->status);
        $this->assertSame('Halaman lebih dari 2 MB.', $result->message);
    }

    public function test_koneksi_gagal(): void
    {
        Http::fake([
            'career.contoh.test/robots.txt' => Http::response('', 404),
            'career.contoh.test/*' => Http::failedConnection(),
        ]);

        $result = $this->fetcher()->fetch('https://career.contoh.test/jobs/1', []);

        $this->assertSame(FetchResult::FAILED, $result->status);
        $this->assertSame('Tidak bisa terhubung ke situs (waktu habis atau koneksi gagal).', $result->message);
    }

    public function test_charset_windows_1252_diubah_ke_utf8(): void
    {
        $body = mb_convert_encoding('<html><body><h1>Café Lowongan</h1></body></html>', 'Windows-1252', 'UTF-8');
        Http::fake([
            'career.contoh.test/robots.txt' => Http::response('', 404),
            'career.contoh.test/*' => Http::response($body, 200, ['Content-Type' => 'text/html; charset=windows-1252']),
        ]);

        $result = $this->fetcher()->fetch('https://career.contoh.test/jobs/1', []);

        $this->assertTrue($result->ok());
        $this->assertTrue(mb_check_encoding($result->html, 'UTF-8'));
        $this->assertStringContainsString('Café Lowongan', $result->html);
    }

    public function test_charset_dari_meta(): void
    {
        $body = mb_convert_encoding('<html><head><meta charset="iso-8859-1"></head><body>Café</body></html>', 'ISO-8859-1', 'UTF-8');
        Http::fake([
            'career.contoh.test/robots.txt' => Http::response('', 404),
            'career.contoh.test/*' => Http::response($body, 200, ['Content-Type' => 'text/html']),
        ]);

        $result = $this->fetcher()->fetch('https://career.contoh.test/jobs/1', []);

        $this->assertStringContainsString('Café', $result->html);
    }

    public function test_alamat_ip_jaringan_lokal_tidak_diambil(): void
    {
        Http::fake();

        $result = $this->fetcher()->fetch('http://192.168.1.1/admin', AiSettings::DEFAULT_BLOCKED);

        $this->assertSame(FetchResult::LOCAL, $result->status);
        $this->assertSame('Alamat ini menuju jaringan lokal atau privat, jadi tidak dibuka.', $result->message);
        Http::assertNothingSent();
    }

    public function test_localhost_tidak_diambil(): void
    {
        Http::fake();

        $result = $this->fetcher()->fetch('http://localhost:47821/lamaran', AiSettings::DEFAULT_BLOCKED);

        $this->assertSame(FetchResult::LOCAL, $result->status);
        Http::assertNothingSent();
    }

    public function test_nama_host_yang_mengarah_ke_ip_privat_tidak_diambil(): void
    {
        Http::fake();

        $result = $this->fetcher(fn (string $host) => $host === 'intranet.contoh.test' ? ['10.0.0.5'] : ['93.184.216.34'])
            ->fetch('https://intranet.contoh.test/jobs', AiSettings::DEFAULT_BLOCKED);

        $this->assertSame(FetchResult::LOCAL, $result->status);
        Http::assertNothingSent();
    }

    public function test_pengalihan_ke_jaringan_lokal_dihentikan(): void
    {
        Http::fake([
            'career.contoh.test/robots.txt' => Http::response('', 404),
            'career.contoh.test/*' => Http::response('', 302, ['Location' => 'http://127.0.0.1/rahasia']),
            '127.0.0.1/*' => $this->html('<html><body>rahasia</body></html>'),
        ]);

        $result = $this->fetcher()->fetch('https://career.contoh.test/jobs/1', AiSettings::DEFAULT_BLOCKED);

        $this->assertSame(FetchResult::LOCAL, $result->status);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '127.0.0.1'));
    }

    public function test_pengalihan_ke_domain_terblokir_dihentikan(): void
    {
        Http::fake([
            'career.contoh.test/robots.txt' => Http::response('', 404),
            'career.contoh.test/*' => Http::response('', 302, ['Location' => 'https://www.linkedin.com/jobs/view/1']),
            '*' => $this->html(),
        ]);

        $result = $this->fetcher()->fetch('https://career.contoh.test/jobs/1', AiSettings::DEFAULT_BLOCKED);

        $this->assertSame(FetchResult::BLOCKED, $result->status);
        $this->assertSame('Halaman ini mengalihkan ke domain di daftar blokir.', $result->message);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'linkedin.com'));
    }
}
