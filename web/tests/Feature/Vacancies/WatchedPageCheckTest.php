<?php

namespace Tests\Feature\Vacancies;

use App\Jobs\CheckWatchedPages;
use App\Models\Vacancy;
use App\Models\VacancyRun;
use App\Models\WatchedPage;
use App\Settings\AiSettings;
use App\Vacancies\Watching\WatchedPageChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\FakesJobPages;
use Tests\TestCase;

class WatchedPageCheckTest extends TestCase
{
    use FakesJobPages, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->useQuickFetcher();
    }

    public function test_halaman_pantauan_menyimpan_lowongan_baru_saja(): void
    {
        Vacancy::create(['url' => 'https://career.contoh.test/jobs/1', 'domain' => 'career.contoh.test', 'source' => 'pantauan', 'read_status' => 'ok']);
        $page = WatchedPage::create(['url' => 'https://career.contoh.test/jobs', 'company' => 'PT Contoh Maju']);
        Http::fake([
            'career.contoh.test/robots.txt' => Http::response('', 404),
            'career.contoh.test/jobs' => $this->htmlResponse('<html><body><a href="/jobs/1">Lama</a><a href="/jobs/2">Baru</a></body></html>'),
            'career.contoh.test/jobs/2' => $this->htmlResponse($this->jobPage(['title' => 'Backend Developer'])),
        ]);

        $result = app(WatchedPageChecker::class)->check($page, AiSettings::DEFAULT_BLOCKED);

        $this->assertSame(1, $result['new']);
        $this->assertSame(1, $result['known']);
        $this->assertSame('1 baru, 1 sudah ada, 0 dilewati, 0 gagal dibaca.', $page->fresh()->last_result);
        $this->assertNotNull($page->fresh()->last_checked_at);
        $this->assertSame($page->id, Vacancy::where('url', 'https://career.contoh.test/jobs/2')->sole()->watched_page_id);
    }

    public function test_halaman_tanpa_link_butuh_browser(): void
    {
        $page = WatchedPage::create(['url' => 'https://spa.contoh.test/careers', 'company' => 'PT SPA']);
        Http::fake([
            'spa.contoh.test/robots.txt' => Http::response('', 404),
            'spa.contoh.test/*' => $this->htmlResponse('<html><body><div id="root"></div></body></html>'),
        ]);

        $result = app(WatchedPageChecker::class)->check($page, AiSettings::DEFAULT_BLOCKED);

        $this->assertSame('Tidak ada link lowongan yang terbaca. Situs ini mungkin butuh browser.', $result['message']);
        $this->assertSame($result['message'], $page->fresh()->last_result);
    }

    public function test_job_mengecek_semua_halaman_aktif(): void
    {
        WatchedPage::create(['url' => 'https://a.contoh.test/jobs', 'company' => 'PT A']);
        WatchedPage::create(['url' => 'https://b.contoh.test/jobs', 'company' => 'PT B']);
        WatchedPage::create(['url' => 'https://c.contoh.test/jobs', 'company' => 'PT C', 'active' => false]);
        Http::fake([
            '*/robots.txt' => Http::response('', 404),
            'a.contoh.test/jobs' => $this->htmlResponse('<a href="/jobs/1">Programmer</a>'),
            'a.contoh.test/jobs/1' => $this->htmlResponse($this->jobPage(['title' => 'Programmer', 'hiringOrganization' => 'PT A'])),
            'b.contoh.test/jobs' => $this->htmlResponse('<p>Belum ada lowongan</p>'),
        ]);
        $run = VacancyRun::create(['kind' => 'pantauan', 'status' => 'queued']);

        (new CheckWatchedPages($run->id))->handle(app(WatchedPageChecker::class));

        $run->refresh();
        $this->assertSame('done', $run->status);
        $this->assertSame(2, $run->summary['pages']);
        $this->assertSame(1, $run->summary['new']);
        $this->assertSame('2 halaman dicek: 1 lowongan baru.', $run->message);
        $this->assertNotNull($run->started_at);
        $this->assertNotNull($run->finished_at);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'c.contoh.test'));
    }

    public function test_job_tanpa_halaman_pantauan(): void
    {
        $run = VacancyRun::create(['kind' => 'pantauan', 'status' => 'queued']);

        (new CheckWatchedPages($run->id))->handle(app(WatchedPageChecker::class));

        $run->refresh();
        $this->assertSame('done', $run->status);
        $this->assertSame('Belum ada perusahaan pantauan. Tambahkan di Pengaturan.', $run->message);
    }
}
