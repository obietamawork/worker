<?php

namespace Tests\Unit\CoverLetter;

use App\CoverLetter\CoverLetterBuilder;
use App\CoverLetter\CoverLetterDraft;
use App\CoverLetter\CoverLetterInput;
use App\CoverLetter\LetterFormat;
use App\CoverLetter\RoleCode;
use App\Profile\Profile;
use App\Profile\ProfileImporter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Tests\Concerns\ReadsProfileFixtures;
use Tests\TestCase;

/**
 * Memakai Tests\TestCase (bukan PHPUnit murni) karena builder membaca config penerima bawaan.
 */
class CoverLetterBuilderTest extends TestCase
{
    use ReadsProfileFixtures;

    private Profile $profile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->profile = app(ProfileImporter::class)->read($this->fixtureDir());
    }

    private function build(array $overrides = []): CoverLetterDraft
    {
        $input = new CoverLetterInput(...array_merge([
            'company' => 'PT Maju Jaya',
            'position' => 'Backend Developer',
            'format' => LetterFormat::Indonesian,
            'address' => 'Jl. Industri No. 5, Semarang',
            'recipient' => null,
            'source' => 'situs JobStreet',
            'attachments' => ['CV', 'Pas foto'],
            'adText' => null,
            'reason' => 'Saya tertarik dengan produk logistik perusahaan.',
            'paragraph' => null,
        ], $overrides));

        return app(CoverLetterBuilder::class)->build($input, $this->profile, CarbonImmutable::parse('2026-12-10'));
    }

    public function test_format_a_lengkap(): void
    {
        $draft = $this->build();

        $this->assertStringContainsString('Yth. Bapak/Ibu Pimpinan HRD', $draft->text);
        $this->assertStringContainsString('Lampiran : 2 berkas', $draft->text);
        $this->assertStringContainsString("1. CV\n2. Pas foto", $draft->text);
        $this->assertStringContainsString('Tempat, tanggal lahir : Klaten, 5 Maret 2002', $draft->text);
        $this->assertStringContainsString('Alamat                : Jl. Contoh No. 1, Klaten 57400', $draft->text);
        $this->assertStringContainsString('Klaten, 10 Desember 2026', $draft->text);
        $this->assertStringContainsString('dari situs JobStreet, saya bermaksud', $draft->text);
        $this->assertStringContainsString('Paragraf R1 contoh', $draft->text);
        $this->assertStringContainsString('Saya tertarik dengan produk logistik perusahaan.', $draft->text);
        $this->assertSame(RoleCode::R1, $draft->paragraph);
        $this->assertSame([], $draft->warnings);
        $this->assertSame('Surat_Lamaran_PT_Maju_Jaya_Backend_Developer.pdf', $draft->filename);
    }

    public function test_format_b_tidak_memuat_data_pribadi(): void
    {
        $draft = $this->build(['format' => LetterFormat::English]);

        $this->assertStringNotContainsString('5 Maret 2002', $draft->text);
        $this->assertStringNotContainsString('Jl. Contoh', $draft->text);
        $this->assertStringContainsString('Dear Hiring Team,', $draft->text);
        $this->assertStringContainsString('10 December 2026', $draft->text);
        $this->assertStringContainsString('Example R1 paragraph', $draft->text);
        $this->assertSame('Cover_Letter_PT_Maju_Jaya_Backend_Developer.pdf', $draft->filename);
    }

    public function test_penerima_diisi_pemilik(): void
    {
        $draft = $this->build(['recipient' => 'Ibu Sari, HR Manager']);

        $this->assertStringContainsString('Yth. Ibu Sari, HR Manager', $draft->text);
    }

    public function test_alamat_dan_alasan_kosong_tidak_meninggalkan_baris_kosong_ganda(): void
    {
        $draft = $this->build(['address' => '  ', 'reason' => null]);

        $this->assertStringNotContainsString("\n\n\n", Str::before($draft->text, 'Hormat saya'));
        $this->assertStringContainsString("PT Maju Jaya\n\nDengan hormat,", $draft->text);
        $this->assertStringNotContainsString('{', $draft->text);
    }

    public function test_ruang_tanda_tangan_tiga_baris(): void
    {
        $this->assertStringContainsString("Hormat saya,\n\n\n\nBudi Contoh", $this->build()->text);
    }

    public function test_tanpa_sumber_memakai_kalimat_pengganti(): void
    {
        $draft = $this->build(['source' => null]);

        $this->assertStringContainsString('Dengan surat ini, saya bermaksud mengajukan lamaran untuk posisi Backend Developer di PT Maju Jaya. Berikut data diri saya:', $draft->text);
        $this->assertStringNotContainsString('{sumber_lowongan}', $draft->text);
        $this->assertStringNotContainsString('Berdasarkan informasi', $draft->text);
    }

    public function test_tanpa_lampiran_menghapus_bagian_lampiran(): void
    {
        $draft = $this->build(['attachments' => []]);

        $this->assertStringNotContainsString('Lampiran', $draft->text);
        $this->assertStringNotContainsString('lampirkan:', $draft->text);
        $this->assertStringContainsString('Perihal  : Lamaran Pekerjaan sebagai Backend Developer', $draft->text);
        $this->assertStringNotContainsString("\n\n\n", Str::before($draft->text, 'Hormat saya'));
    }

    public function test_skck_kedaluwarsa_memberi_peringatan(): void
    {
        $draft = $this->build(['attachments' => ['CV', 'SKCK']]);

        $this->assertContains('SKCK sudah kedaluwarsa (berlaku sampai 1 Januari 2026)', $draft->warnings);
        $this->assertStringContainsString("1. CV\n2. SKCK", $draft->text);
    }

    public function test_skck_masih_berlaku_tanpa_peringatan(): void
    {
        $input = new CoverLetterInput('PT A', 'Staff', LetterFormat::Indonesian, null, null, null, ['SKCK'], null, null, null);
        $draft = app(CoverLetterBuilder::class)->build($input, $this->profile, CarbonImmutable::parse('2025-12-31'));

        $this->assertSame([], $draft->warnings);
    }

    public function test_lampiran_diabaikan_di_format_b(): void
    {
        $draft = $this->build(['format' => LetterFormat::English, 'attachments' => ['SKCK']]);

        $this->assertSame([], $draft->warnings);
        $this->assertStringNotContainsString('SKCK', $draft->text);
    }

    public function test_mt_menambah_kalimat_tambahan(): void
    {
        $draft = $this->build(['position' => 'Management Trainee']);

        $this->assertSame(RoleCode::R4, $draft->paragraph);
        $this->assertStringContainsString(
            $this->profile->paragraph(RoleCode::R4, LetterFormat::Indonesian).' '.$this->profile->mtSentence(LetterFormat::Indonesian),
            $draft->text,
        );
    }

    public function test_r4_bukan_mt_tanpa_kalimat_tambahan(): void
    {
        $draft = $this->build(['position' => 'Account Executive']);

        $this->assertSame(RoleCode::R4, $draft->paragraph);
        $this->assertStringNotContainsString($this->profile->mtSentence(LetterFormat::Indonesian), $draft->text);
    }

    public function test_paragraf_dari_teks_iklan(): void
    {
        $draft = $this->build(['position' => 'Staff IT', 'adText' => 'Membangun chatbot berbasis LLM']);

        $this->assertSame(RoleCode::R2, $draft->paragraph);
        $this->assertStringContainsString('Paragraf R2 contoh', $draft->text);
    }

    public function test_paragraf_pilihan_manual_menang(): void
    {
        $draft = $this->build(['position' => 'Sales', 'paragraph' => RoleCode::R2]);

        $this->assertSame(RoleCode::R2, $draft->paragraph);
        $this->assertStringContainsString('Paragraf R2 contoh', $draft->text);
    }

    public function test_karakter_khusus_aman_di_nama_file(): void
    {
        $company = 'PT A&B / Tbk. <b>"X"</b>';
        $draft = $this->build(['company' => $company, 'source' => null]);

        $this->assertSame('Surat_Lamaran_PT_A_B_Tbk_b_X_b_Backend_Developer.pdf', $draft->filename);
        $this->assertStringContainsString("\n".$company."\n", $draft->text);
        $this->assertStringContainsString(
            'Dengan surat ini, saya bermaksud mengajukan lamaran untuk posisi Backend Developer di '.$company.'.',
            $draft->text,
        );
    }

    public function test_nama_tanpa_huruf_latin_tetap_punya_nama_file(): void
    {
        $draft = $this->build(['company' => '株式会社', 'position' => '開発者']);

        $this->assertSame('Surat_Lamaran_Perusahaan_Posisi.pdf', $draft->filename);
    }

    public function test_nama_file_dipotong_50_karakter_per_bagian(): void
    {
        $draft = $this->build(['company' => str_repeat('Abcde ', 20)]);

        $this->assertSame('Surat_Lamaran_'.rtrim(substr(str_repeat('Abcde_', 20), 0, 50), '_').'_Backend_Developer.pdf', $draft->filename);
    }

    public function test_karakter_tak_terlihat_dari_salinan_dibuang(): void
    {
        $draft = $this->build(['company' => "PT\u{200B} Maju Jaya", 'reason' => "Alasan\u{FEFF} saya."]);

        $this->assertStringNotContainsString("\u{200B}", $draft->text);
        $this->assertStringNotContainsString("\u{FEFF}", $draft->text);
        $this->assertStringContainsString("Yth. Bapak/Ibu Pimpinan HRD\nPT Maju Jaya\n", $draft->text);
    }

    public function test_input_berkurung_kurawal_tidak_diganti(): void
    {
        $draft = $this->build(['reason' => 'Saya suka {posisi} ini.']);

        $this->assertStringContainsString('Saya suka {posisi} ini.', $draft->text);
        $this->assertSame([], $draft->warnings);
    }
}
