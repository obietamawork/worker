<?php

namespace Tests\Feature\CoverLetter;

use App\CoverLetter\CoverLetterBuilder;
use App\CoverLetter\CoverLetterInput;
use App\CoverLetter\CoverLetterPdf;
use App\CoverLetter\LetterFormat;
use App\CoverLetter\LetterLayout;
use App\Profile\ProfileImporter;
use Carbon\CarbonImmutable;
use Tests\Concerns\ReadsProfileFixtures;
use Tests\TestCase;

class CoverLetterPdfTest extends TestCase
{
    use ReadsProfileFixtures;

    private function draftText(): string
    {
        $profile = app(ProfileImporter::class)->read($this->fixtureDir());
        $input = new CoverLetterInput(
            company: 'PT Maju Jaya',
            position: 'Backend Developer',
            format: LetterFormat::Indonesian,
            address: 'Jl. Industri No. 5, Semarang',
            source: 'situs JobStreet',
            attachments: ['CV', 'Pas foto'],
        );

        return app(CoverLetterBuilder::class)->build($input, $profile, CarbonImmutable::parse('2026-12-10'))->text;
    }

    public function test_surat_biasa_menjadi_pdf_satu_halaman(): void
    {
        $out = app(CoverLetterPdf::class)->render($this->draftText());

        $this->assertStringStartsWith('%PDF', $out['bytes']);
        $this->assertSame(1, $out['pages']);
    }

    public function test_surat_panjang_tetap_dibuat_dan_halamannya_terhitung(): void
    {
        $long = $this->draftText().str_repeat("\n\n".str_repeat('Paragraf panjang. ', 40), 10);

        $out = app(CoverLetterPdf::class)->render($long);

        $this->assertStringStartsWith('%PDF', $out['bytes']);
        $this->assertGreaterThan(1, $out['pages']);
    }

    public function test_teks_html_ditampilkan_apa_adanya(): void
    {
        $html = view('pdf.cover-letter', ['blocks' => LetterLayout::blocks('PT <b>"X"</b>')])->render();

        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('&lt;b&gt;', $html);
    }
}
