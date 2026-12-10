<?php

namespace Tests\Unit\Profile;

use App\Profile\Parsing\CvParser;
use App\Profile\Parsing\ProfileParseException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Concerns\ReadsProfileFixtures;

class CvParserTest extends TestCase
{
    use ReadsProfileFixtures;

    private function parse(string $md, string $file = 'CV.md'): array
    {
        return (new CvParser)->parse($md, $file);
    }

    private static function cvFixture(): string
    {
        return file_get_contents(dirname(__DIR__, 2).'/Fixtures/profil/CV.md');
    }

    private function section(array $cv, string $title): array
    {
        foreach ($cv['sections'] as $section) {
            if ($section['title'] === $title) {
                return $section;
            }
        }

        $this->fail("Bagian {$title} tidak ada");
    }

    public function test_kepala_dokumen(): void
    {
        $cv = $this->parse($this->fixture('CV.md'));

        $this->assertSame('Budi Contoh', $cv['name']);
        $this->assertSame('Staf IT | Jaringan dan Aplikasi Web', $cv['title']);
        $this->assertSame([
            ['Klaten, Jawa Tengah', '+62 800-0000-0000', 'budi.contoh@example.com'],
            ['linkedin.com/in/budi-contoh', 'github.com/budicontoh'],
        ], $cv['contacts']);
        $this->assertSame('Profil', $cv['sections'][0]['title']);
    }

    public function test_entri_memakai_tanda_pemisah_terakhir_dan_subjudul(): void
    {
        $cv = $this->parse($this->fixture('CV.md'));

        $this->assertSame(
            ['type' => 'entry', 'title' => 'Universitas Contoh', 'date' => '2020 - 2024', 'subtitle' => 'S1 Informatika, IPK 3,50 | Lulus 2024'],
            $this->section($cv, 'Pendidikan')['blocks'][0],
        );
        $this->assertSame(
            ['type' => 'entry', 'title' => 'Staf IT, PT Contoh Jaya', 'date' => 'Januari 2024 - sekarang', 'subtitle' => null],
            $this->section($cv, 'Pengalaman Kerja')['blocks'][0],
        );

        $kkn = $this->section($cv, 'Pengabdian Masyarakat')['blocks'][0];
        $this->assertSame('KKN Contoh | Desa Contoh, Klaten', $kkn['title']);
        $this->assertSame('1 - 31 Januari 2023', $kkn['date']);
    }

    public function test_paragraf_dan_butir_menyimpan_tebal_apa_adanya(): void
    {
        $cv = $this->parse($this->fixture('CV.md'));

        $pendidikan = $this->section($cv, 'Pendidikan')['blocks'];
        $this->assertSame(['type' => 'paragraph', 'lines' => ['**Tugas Akhir:** Aplikasi Inventaris Sekolah Contoh']], $pendidikan[1]);
        $this->assertSame('bullets', $pendidikan[2]['type']);
        $this->assertCount(2, $pendidikan[2]['items']);

        $this->assertSame(
            ['type' => 'bullets', 'items' => ['**Sertifikat Contoh**, Penerbit Contoh | Agustus 2026']],
            $this->section($cv, 'Sertifikasi')['blocks'][0],
        );
    }

    public function test_versi_bisnis_tidak_ikut_bagian_dan_terbaca(): void
    {
        $cv = $this->parse($this->fixture('CV.md'));

        $this->assertNotContains('Versi Bisnis', array_column($cv['sections'], 'title'));
        $this->assertSame('Fresh Graduate | Penjualan dan Teknologi', $cv['business']['title']);
        $this->assertSame('paragraph', $cv['business']['profile'][0]['type']);
        $this->assertStringStartsWith('Lulusan S1 Informatika', $cv['business']['profile'][0]['lines'][0]);

        $order = $cv['business']['order'];
        $this->assertEqualsCanonicalizing(array_column($cv['sections'], 'title'), $order);
        $this->assertLessThan(array_search('Pengabdian Masyarakat', $order), array_search('Pengalaman Wirausaha', $order));
    }

    public function test_urutan_bagian_opsional(): void
    {
        $md = substr(self::cvFixture(), 0, strpos(self::cvFixture(), '### Urutan bagian'));

        $this->assertNull($this->parse($md)['business']['order']);
    }

    public function test_crlf_dan_spasi_akhir_baris_sama_dengan_lf(): void
    {
        $lf = $this->fixture('CV.md');
        $crlf = str_replace("\n", "  \r\n", $lf);

        $this->assertSame($this->parse($lf), $this->parse($crlf));
    }

    public function test_bom_utf8_dari_notepad_atau_powershell_terbaca_sama(): void
    {
        $lf = $this->fixture('CV.md');

        $this->assertSame($this->parse($lf), $this->parse("\u{FEFF}".$lf));
        $this->assertSame($this->parse($lf), $this->parse("\u{FEFF}".str_replace("\n", "\r\n", $lf)));
    }

    public function test_resume_inggris_terbaca(): void
    {
        $resume = $this->parse($this->fixture('Resume.md'), 'Resume.md');

        $this->assertSame('Budi Contoh', $resume['name']);
        $this->assertSame('IT Staff | Networking and Web Applications', $resume['title']);
        $this->assertSame('Summary', $resume['sections'][0]['title']);
        $this->assertContains('Entrepreneurial Experience', $resume['business']['order']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function rusak(): iterable
    {
        $md = self::cvFixture();

        yield 'judul dokumen tanpa nama' => [str_replace('# CV - Budi Contoh', '# CV Budi Contoh', $md), 'CV.md baris 1:'];
        yield 'baris judul tebal hilang' => [str_replace("**Staf IT | Jaringan dan Aplikasi Web**\n", '', $md), 'CV.md: baris judul tebal'];
        yield 'versi bisnis hilang' => [substr($md, 0, strpos($md, '## Versi Bisnis')), 'CV.md: bagian "## Versi Bisnis" tidak ditemukan'];
        yield 'versi bisnis bukan bagian terakhir' => [$md."\n## Lain\n\nTeks.\n", '"## Versi Bisnis" harus menjadi bagian terakhir'];
        yield 'judul bisnis kosong' => [str_replace("### Judul\n\n**Fresh Graduate | Penjualan dan Teknologi**\n", "### Judul\n", $md), '"### Judul" di Versi Bisnis kosong'];
        yield 'profil bisnis kosong' => [preg_replace('/### Profil\n\n[^\n]+\n/', "### Profil\n", $md), '"### Profil" di Versi Bisnis kosong'];
        yield 'urutan salah ketik' => [str_replace("- Pendidikan\n", "- Pendidikn\n", $md), 'tidak ada bagian "Pendidikn"'];
        yield 'urutan kurang satu' => [str_replace("- Sertifikasi\n", '', $md), 'bagian "Sertifikasi" belum disebut'];
        yield 'urutan dobel' => [str_replace("- Keahlian\n", "- Keahlian\n- Pendidikan\n", $md), 'bagian "Pendidikan" disebut dua kali'];
        yield 'subjudul tidak dikenal' => [$md."\n### Lainnya\n\nTeks.\n", '"### Lainnya" tidak dikenal di Versi Bisnis'];
    }

    #[DataProvider('rusak')]
    public function test_masalah_format_dilaporkan_dengan_nomor_baris(string $md, string $expected): void
    {
        try {
            $this->parse($md);
            $this->fail('ProfileParseException tidak dilempar');
        } catch (ProfileParseException $e) {
            $this->assertStringContainsString($expected, implode("\n", $e->problems()));
        }
    }

    public function test_nomor_baris_urutan_yang_salah(): void
    {
        $md = str_replace("- Pendidikan\n", "- Pendidikn\n", self::cvFixture());
        $line = 1 + substr_count(substr($md, 0, strpos($md, '- Pendidikn')), "\n");

        try {
            $this->parse($md);
            $this->fail('ProfileParseException tidak dilempar');
        } catch (ProfileParseException $e) {
            $this->assertStringContainsString("CV.md baris {$line}: ", implode("\n", $e->problems()));
        }
    }
}
