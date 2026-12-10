<?php

namespace Tests\Unit\Cv;

use App\Cv\CvLayout;
use App\Cv\CvVariant;
use App\Profile\Parsing\CvParser;
use PHPUnit\Framework\TestCase;
use Tests\Concerns\ReadsProfileFixtures;

class CvLayoutTest extends TestCase
{
    use ReadsProfileFixtures;

    private function parsed(): array
    {
        return (new CvParser)->parse($this->fixture('CV.md'), 'CV.md');
    }

    private function blocksOf(array $doc, string $title): array
    {
        foreach ($doc['sections'] as $section) {
            if ($section['title'] === $title) {
                return $section['blocks'];
            }
        }

        $this->fail("Bagian {$title} tidak ada");
    }

    public function test_teknologi_sama_dengan_isi_file(): void
    {
        $parsed = $this->parsed();
        $doc = CvLayout::apply($parsed, CvVariant::Technology);

        $this->assertSame($parsed['name'], $doc['name']);
        $this->assertSame($parsed['title'], $doc['title']);
        $this->assertSame($parsed['contacts'], $doc['contacts']);
        $this->assertSame($parsed['sections'], $doc['sections']);
        $this->assertArrayNotHasKey('business', $doc);
    }

    public function test_bisnis_mengganti_judul_profil_dan_urutan(): void
    {
        $parsed = $this->parsed();
        $doc = CvLayout::apply($parsed, CvVariant::Business);

        $this->assertSame('Fresh Graduate | Penjualan dan Teknologi', $doc['title']);
        $this->assertSame($parsed['business']['profile'], $this->blocksOf($doc, 'Profil'));
        $this->assertSame($parsed['business']['order'], array_column($doc['sections'], 'title'));
        $this->assertSame($this->blocksOf($parsed, 'Pendidikan'), $this->blocksOf($doc, 'Pendidikan'));
        $this->assertArrayNotHasKey('business', $doc);
    }

    public function test_bisnis_tanpa_urutan_memakai_urutan_file(): void
    {
        $parsed = $this->parsed();
        $parsed['business']['order'] = null;

        $doc = CvLayout::apply($parsed, CvVariant::Business);

        $this->assertSame(array_column($parsed['sections'], 'title'), array_column($doc['sections'], 'title'));
        $this->assertSame($parsed['business']['profile'], $this->blocksOf($doc, 'Profil'));
    }

    public function test_karakter_tak_terlihat_dibuang(): void
    {
        $parsed = $this->parsed();
        $parsed['title'] = "Staf\u{200B} IT";
        $parsed['sections'][0]['blocks'][0]['lines'][0] = "Lulusan\u{FEFF} S1";

        $doc = CvLayout::apply($parsed, CvVariant::Technology);

        $this->assertSame('Staf IT', $doc['title']);
        $this->assertSame('Lulusan S1', $doc['sections'][0]['blocks'][0]['lines'][0]);
    }
}
