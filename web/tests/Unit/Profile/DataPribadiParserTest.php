<?php

namespace Tests\Unit\Profile;

use App\Profile\Parsing\DataPribadiParser;
use App\Profile\Parsing\ProfileParseException;
use PHPUnit\Framework\TestCase;
use Tests\Concerns\ReadsProfileFixtures;

class DataPribadiParserTest extends TestCase
{
    use ReadsProfileFixtures;

    public function test_membaca_data_diri(): void
    {
        $d = (new DataPribadiParser)->parse($this->fixture('DataPribadi.md'));

        $this->assertSame('2002-03-05', $d['birth_date']);
        $this->assertSame('Klaten, 5 Maret 2002', $d['birth_place_date']);
        $this->assertSame('Jl. Contoh No. 1, Klaten 57400', $d['address']);
    }

    public function test_membaca_lampiran_status_dan_masa_berlaku(): void
    {
        $d = (new DataPribadiParser)->parse($this->fixture('DataPribadi.md'));
        $attachments = collect($d['attachments']);

        $this->assertSame(['CV', 'Pas foto', 'Ijazah S1', 'SKCK'], $attachments->pluck('name')->all());
        $this->assertSame('2026-01-01', $attachments->firstWhere('name', 'SKCK')['expires_on']);
        $this->assertFalse($attachments->firstWhere('name', 'Ijazah S1')['available']);
        $this->assertTrue($attachments->firstWhere('name', 'CV')['available']);
        $this->assertNull($attachments->firstWhere('name', 'CV')['expires_on']);
    }

    public function test_nilai_berkurung_siku_dan_akhiran_windows(): void
    {
        $markdown = str_replace(
            ['Klaten, 5 Maret 2002', 'Berlaku sampai: 1 Januari 2026', "\n"],
            ['[Klaten, 05 maret 2002]', 'Berlaku sampai: [01 januari 2026]', "\r\n"],
            $this->fixture('DataPribadi.md'),
        );

        $d = (new DataPribadiParser)->parse($markdown);

        $this->assertSame('Klaten, 05 maret 2002', $d['birth_place_date']);
        $this->assertSame('2002-03-05', $d['birth_date']);
        $this->assertSame('2026-01-01', collect($d['attachments'])->firstWhere('name', 'SKCK')['expires_on']);
    }

    public function test_baris_hilang_dilaporkan_sekaligus(): void
    {
        $markdown = preg_replace('/^\| (Tempat, tanggal lahir|Alamat lengkap) \|.*$/m', '', $this->fixture('DataPribadi.md'));

        try {
            (new DataPribadiParser)->parse($markdown);
            $this->fail('ProfileParseException tidak dilempar');
        } catch (ProfileParseException $e) {
            $problems = implode("\n", $e->problems());
            $this->assertCount(2, $e->problems());
            $this->assertStringContainsString('DataPribadi.md', $problems);
            $this->assertStringContainsString('Tempat, tanggal lahir', $problems);
            $this->assertStringContainsString('Alamat lengkap', $problems);
        }
    }
}
