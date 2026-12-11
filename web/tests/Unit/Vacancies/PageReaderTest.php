<?php

namespace Tests\Unit\Vacancies;

use App\Vacancies\Reading\PageReader;
use PHPUnit\Framework\TestCase;

class PageReaderTest extends TestCase
{
    /** @param array<mixed>|string $data */
    private function page(array|string $data, string $body = ''): string
    {
        $json = is_string($data) ? $data : json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return '<html><head><script type="application/ld+json">'.$json.'</script></head><body>'.$body.'</body></html>';
    }

    /** @return array<string, mixed> */
    private function posting(array $extra = []): array
    {
        return array_merge([
            '@context' => 'https://schema.org',
            '@type' => 'JobPosting',
            'title' => 'Junior Software Engineer',
            'hiringOrganization' => ['@type' => 'Organization', 'name' => 'PT Contoh Maju'],
        ], $extra);
    }

    public function test_jobposting_objek_tunggal(): void
    {
        $html = $this->page($this->posting([
            'jobLocation' => ['@type' => 'Place', 'address' => ['addressLocality' => 'Semarang', 'addressRegion' => 'Jawa Tengah']],
            'validThrough' => '2026-12-31T23:59:00+07:00',
            'baseSalary' => ['currency' => 'IDR', 'value' => ['minValue' => 5000000, 'maxValue' => 7000000, 'unitText' => 'MONTH']],
            'description' => '<p>IPK min. 3,00</p><ul><li>S1 Informatika</li></ul>',
        ]));

        $read = (new PageReader)->read($html);

        $this->assertSame('Junior Software Engineer', $read->position);
        $this->assertSame('PT Contoh Maju', $read->company);
        $this->assertSame('Semarang, Jawa Tengah', $read->location);
        $this->assertSame('2026-12-31', $read->deadline?->toDateString());
        $this->assertSame('Rp5.000.000 - Rp7.000.000 per bulan', $read->salary);
        $this->assertMatchesRegularExpression('/IPK min\. 3,00\s*\n\s*S1 Informatika/u', $read->adText);
        $this->assertTrue($read->structured);
    }

    public function test_jobposting_di_dalam_graph_dan_array(): void
    {
        $graph = $this->page([
            '@context' => 'https://schema.org',
            '@graph' => [
                ['@type' => 'Organization', 'name' => 'Situs Karier'],
                ['@type' => ['JobPosting'], 'title' => 'Data Analyst', 'hiringOrganization' => ['name' => 'PT Graf']],
            ],
        ]);
        $list = $this->page([
            ['@type' => 'BreadcrumbList'],
            $this->posting(['title' => 'Sales Executive']),
        ]);

        $this->assertSame('Data Analyst', (new PageReader)->read($graph)->position);
        $this->assertSame('PT Graf', (new PageReader)->read($graph)->company);
        $this->assertSame('Sales Executive', (new PageReader)->read($list)->position);
    }

    public function test_hiring_organization_berupa_teks(): void
    {
        $read = (new PageReader)->read($this->page($this->posting(['hiringOrganization' => 'CV Teks Saja'])));

        $this->assertSame('CV Teks Saja', $read->company);
    }

    public function test_json_ld_rusak_dilewati(): void
    {
        $html = '<html><head>'
            .'<script type="application/ld+json">{"@type": "JobPosting", "title": </script>'
            .'<script type="application/ld+json">'.json_encode($this->posting(['title' => 'Backend Developer'])).'</script>'
            .'</head><body></body></html>';

        $read = (new PageReader)->read($html);

        $this->assertSame('Backend Developer', $read->position);
        $this->assertTrue($read->structured);
    }

    public function test_tanpa_json_ld_pakai_og_dan_teks(): void
    {
        $html = '<html><head><meta property="og:title" content="Programmer - Djarum">'
            .'<meta property="og:site_name" content="Djarum Career"></head><body>'
            .'<nav>Menu</nav><main><h2>Kualifikasi</h2><p>IPK minimal 3.0</p></main><script>x()</script></body></html>';

        $read = (new PageReader)->read($html);

        $this->assertSame('Programmer - Djarum', $read->position);
        $this->assertSame('Djarum Career', $read->company);
        $this->assertStringContainsString('IPK minimal 3.0', $read->adText);
        $this->assertStringNotContainsString('Menu', $read->adText);
        $this->assertStringNotContainsString('x()', $read->adText);
        $this->assertFalse($read->structured);
    }

    public function test_og_title_berisi_nama_situs_diganti_h1(): void
    {
        // Seperti career.djarum.com: og:title dan og:site_name sama-sama nama situs, judul lowongan ada di h1.
        $html = '<html><head><title>Djarum Karier</title><meta property="og:title" content="Djarum Karier">'
            .'<meta property="og:site_name" content="Djarum Karier"></head><body>'
            .'<h1>Building Operations Specialist</h1><p>Kualifikasi</p></body></html>';

        $read = (new PageReader)->read($html, 'Lihat detail');

        $this->assertSame('Building Operations Specialist', $read->position);
        $this->assertSame('Djarum Karier', $read->company);
    }

    public function test_h1_berisi_nama_situs_bukan_posisi(): void
    {
        // h1 yang hanya logo/nama situs akan membuat surat 📄 untuk posisi "Contoh Karier".
        $html = '<html><head><meta property="og:site_name" content="Contoh Karier"></head>'
            .'<body><h1>Contoh Karier</h1><p>Kualifikasi</p></body></html>';

        $this->assertSame('Programmer', (new PageReader)->read($html, 'Programmer')->position);
        $this->assertNull((new PageReader)->read($html)->position);
    }

    public function test_judul_cadangan(): void
    {
        $read = (new PageReader)->read('<html><body><p>Kami membuka lowongan.</p></body></html>', 'Lowongan Admin Gudang');

        $this->assertSame('Lowongan Admin Gudang', $read->position);
        $this->assertNull($read->company);
    }

    public function test_gaji_tanpa_angka_null(): void
    {
        $read = (new PageReader)->read($this->page($this->posting([
            'baseSalary' => ['currency' => 'IDR', 'value' => ['unitText' => 'MONTH']],
        ])));

        $this->assertNull($read->salary);
    }

    public function test_teks_dipotong_20000(): void
    {
        $read = (new PageReader)->read($this->page($this->posting(['description' => str_repeat('a', 30000)])));

        $this->assertSame(20000, mb_strlen($read->adText));
    }
}
