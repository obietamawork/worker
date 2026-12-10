<?php

namespace Tests\Unit\Profile;

use App\Profile\Parsing\CoverLetterParser;
use App\Profile\Parsing\ProfileParseException;
use PHPUnit\Framework\TestCase;
use Tests\Concerns\ReadsProfileFixtures;

class CoverLetterParserTest extends TestCase
{
    use ReadsProfileFixtures;

    public function test_membaca_semua_bagian(): void
    {
        $r = (new CoverLetterParser)->parse($this->fixture('CoverLetter.md'));

        $this->assertStringContainsString('Lampiran : {jumlah_lampiran} berkas', $r['format_a']);
        $this->assertStringStartsWith('Klaten, {tanggal}', $r['format_a']);
        $this->assertStringEndsWith('Budi Contoh', $r['format_a']);
        $this->assertStringContainsString('Dear {penerima},', $r['format_b']);
        $this->assertSame(['R1', 'R2', 'R3', 'R4'], array_keys($r['paragraphs']));
        $this->assertSame('Paragraf R3 contoh: saya menerjemahkan kebutuhan klien menjadi sistem yang bisa dipakai.', $r['paragraphs']['R3']['id']);
        $this->assertSame('Example R4 paragraph: I have started a small business and sold directly.', $r['paragraphs']['R4']['en']);
        $this->assertSame('Dengan surat ini, saya bermaksud mengajukan lamaran untuk posisi {posisi} di {nama_perusahaan}.', $r['no_source_sentence']);
        $this->assertSame('Saya juga pernah menjadi ketua panitia acara kampus.', $r['mt_sentence']['id']);
        $this->assertSame('I have also led a campus event as head of the committee.', $r['mt_sentence']['en']);
        $this->assertSame(['M1', 'M2', 'M3', 'M4', 'M5', 'M6', 'M7'], array_keys($r['motivations']));
        $this->assertSame('Motivasi M5 contoh.', $r['motivations']['M5']['id']);
        $this->assertSame('Example M7 motivation.', $r['motivations']['M7']['en']);
        $this->assertStringStartsWith('Dengan hormat,', $r['text_a']);
        $this->assertStringEndsWith('Budi Contoh', $r['text_a']);
        $this->assertStringStartsWith('Dear {penerima},', $r['text_b']);
    }

    public function test_motivasi_dan_versi_teks_hilang_dilaporkan(): void
    {
        $markdown = $this->fixture('CoverLetter.md');
        $markdown = preg_replace('/### M3\..*?(?=### M4\.)/s', '', $markdown);
        $markdown = preg_replace('/(### M6\..*?)\*\*EN:\*\*\n```\n.*?\n```\n/s', '$1', $markdown);
        $markdown = str_replace('## Versi teks B', '## Versi lain', $markdown);

        try {
            (new CoverLetterParser)->parse($markdown);
            $this->fail('ProfileParseException tidak dilempar');
        } catch (ProfileParseException $e) {
            $problems = implode("\n", $e->problems());
            $this->assertCount(3, $e->problems());
            $this->assertStringContainsString('M3', $problems);
            $this->assertStringContainsString('M6', $problems);
            $this->assertStringContainsString('**EN:**', $problems);
            $this->assertStringContainsString('Versi teks B', $problems);
        }
    }

    public function test_kalimat_motivasi_berisi_isian_ditolak(): void
    {
        $markdown = str_replace('Motivasi M2 contoh.', 'Saya ingin bergabung dengan {nama_perusahaan}.', $this->fixture('CoverLetter.md'));

        try {
            (new CoverLetterParser)->parse($markdown);
            $this->fail('ProfileParseException tidak dilempar');
        } catch (ProfileParseException $e) {
            $problems = implode("\n", $e->problems());
            $this->assertStringContainsString('M2', $problems);
            $this->assertStringContainsString('{nama_perusahaan}', $problems);
        }
    }

    public function test_hasil_sama_untuk_akhiran_baris_windows(): void
    {
        $parser = new CoverLetterParser;
        $markdown = $this->fixture('CoverLetter.md');

        $this->assertEquals($parser->parse($markdown), $parser->parse(str_replace("\n", "\r\n", $markdown)));
    }

    public function test_bagian_hilang_dilaporkan_sekaligus(): void
    {
        $markdown = $this->fixture('CoverLetter.md');
        $withoutR3 = preg_replace('/### R3\..*?(?=### R4\.)/s', '', $markdown);
        $withoutBoth = str_replace('## Format B', '## Format Lain', $withoutR3);

        try {
            (new CoverLetterParser)->parse($withoutBoth);
            $this->fail('ProfileParseException tidak dilempar');
        } catch (ProfileParseException $e) {
            $problems = implode("\n", $e->problems());
            $this->assertCount(2, $e->problems());
            $this->assertStringContainsString('CoverLetter.md', $problems);
            $this->assertStringContainsString('R3', $problems);
            $this->assertStringContainsString('Format B', $problems);
        }
    }
}
