<?php

namespace Tests\Unit\Vacancies;

use App\Vacancies\Watching\LinkCollector;
use PHPUnit\Framework\TestCase;

class LinkCollectorTest extends TestCase
{
    private const PAGE = 'https://career.contoh.test/jobs';

    private function collect(string $body, string $head = ''): array
    {
        return (new LinkCollector)->collect('<html><head>'.$head.'</head><body>'.$body.'</body></html>', self::PAGE);
    }

    public function test_link_lowongan_di_host_yang_sama_disimpan(): void
    {
        $links = $this->collect(
            '<a href="/jobs/139/show">Lihat</a>'
            .'<a href="https://career.contoh.test/karir/sales-executive">Sales</a>'
            .'<a href="/about">Tentang kami</a>'
            .'<a href="https://lain.test/jobs/1">Lowongan lain</a>'
            .'<a href="#top">Ke atas</a>'
            .'<a href="mailto:hr@contoh.test">Email HR</a>'
            .'<a href="/jobs">Semua lowongan</a>'
        );

        $this->assertSame([
            'https://career.contoh.test/jobs/139/show',
            'https://career.contoh.test/karir/sales-executive',
        ], $links);
    }

    public function test_teks_link_peran_disimpan(): void
    {
        $links = $this->collect('<a href="/p/99">Junior Programmer</a><a href="/p/100">Kebijakan privasi</a><a href="/p/101">Submit</a>');

        $this->assertSame(['https://career.contoh.test/p/99'], $links);
    }

    public function test_daftar_json_ld_dibaca(): void
    {
        $itemList = json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'ItemList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'url' => 'https://career.contoh.test/o/1'],
                ['@type' => 'ListItem', 'position' => 2, 'url' => '/o/2'],
            ],
        ]);

        $links = $this->collect('', '<script type="application/ld+json">'.$itemList.'</script>');

        $this->assertSame(['https://career.contoh.test/o/1', 'https://career.contoh.test/o/2'], $links);
    }

    public function test_paling_banyak_50(): void
    {
        $body = '';
        for ($i = 1; $i <= 60; $i++) {
            $body .= "<a href=\"/jobs/{$i}\">Lowongan {$i}</a><a href=\"/jobs/{$i}?utm_source=x\">lagi</a>";
        }

        $links = $this->collect($body);

        $this->assertCount(50, $links);
        $this->assertSame('https://career.contoh.test/jobs/1', $links[0]);
        $this->assertSame('https://career.contoh.test/jobs/50', $links[49]);
    }
}
