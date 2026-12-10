<?php

namespace Tests\Concerns;

use App\Vacancies\Fetch\PageFetcher;
use Illuminate\Support\Facades\Http;

trait FakesJobPages
{
    /** Pengambil halaman tanpa jeda dan tanpa DNS sungguhan; semua host dianggap publik. */
    protected function quickFetcher(): PageFetcher
    {
        return new PageFetcher(fn (int $microseconds) => null, fn (string $host) => ['93.184.216.34']);
    }

    /** Dipakai test yang mengambil PageFetcher dari container (job, controller). */
    protected function useQuickFetcher(): void
    {
        $this->app->instance(PageFetcher::class, $this->quickFetcher());
    }

    /** @param array<string, mixed> $posting */
    protected function jobPage(array $posting = [], string $body = ''): string
    {
        $data = array_merge([
            '@context' => 'https://schema.org',
            '@type' => 'JobPosting',
            'title' => 'Junior Software Engineer',
            'hiringOrganization' => ['@type' => 'Organization', 'name' => 'PT Contoh Maju'],
            'validThrough' => '2026-12-31T23:59:00+07:00',
            'description' => '<p>IPK min. 3,00</p><p>Fresh graduate are welcome</p>',
        ], $posting);

        return '<html><head><script type="application/ld+json">'.json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            .'</script></head><body>'.$body.'</body></html>';
    }

    protected function htmlResponse(string $html, int $status = 200)
    {
        return Http::response($html, $status, ['Content-Type' => 'text/html; charset=utf-8']);
    }
}
