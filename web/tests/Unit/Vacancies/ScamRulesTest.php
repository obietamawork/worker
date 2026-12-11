<?php

namespace Tests\Unit\Vacancies;

use App\Vacancies\Checking\ScamRules;
use PHPUnit\Framework\TestCase;

class ScamRulesTest extends TestCase
{
    private function flags(?string $ad): array
    {
        return (new ScamRules)->flags($ad);
    }

    public function test_biaya_pelatihan_ditandai(): void
    {
        $this->assertSame(
            [['flag' => 'Diminta membayar biaya', 'quote' => 'Peserta wajib membayar biaya pelatihan Rp1.500.000.']],
            $this->flags("Kami membuka lowongan Admin.\nPeserta wajib membayar biaya pelatihan Rp1.500.000. Pelatihan 3 hari."),
        );
    }

    public function test_biaya_lain_dan_bahasa_inggris_ditandai(): void
    {
        $this->assertSame('Diminta membayar biaya', $this->flags('Transfer uang seragam Rp250.000 ke rekening panitia.')[0]['flag'] ?? null);
        $this->assertSame('Diminta membayar biaya', $this->flags('A registration fee of $50 is required before the interview.')[0]['flag'] ?? null);
        $this->assertSame('Diminta membayar biaya', $this->flags('Biaya administrasi dan medical check up ditanggung pelamar.')[0]['flag'] ?? null);
    }

    public function test_penyangkalan_biaya_tidak_ditandai(): void
    {
        $this->assertSame([], $this->flags('Seluruh proses rekrutmen tidak dipungut biaya apapun.'));
        $this->assertSame([], $this->flags('This recruitment is free of charge. We never ask for a registration fee.'));
        $this->assertSame([], $this->flags('Pelatihan gratis selama 3 bulan, tanpa biaya pelatihan.'));
    }

    public function test_wajib_pesan_tiket_ditandai(): void
    {
        $this->assertSame(
            [['flag' => 'Wajib memesan tiket/penginapan tertentu', 'quote' => 'Tiket dan penginapan wajib dipesan melalui Travel Sejahtera.']],
            $this->flags('Tes di Jakarta. Tiket dan penginapan wajib dipesan melalui Travel Sejahtera.'),
        );
        $this->assertSame('Wajib memesan tiket/penginapan tertentu', $this->flags('Peserta harus memesan hotel lewat agen kami.')[0]['flag'] ?? null);
    }

    public function test_bumn_dengan_email_gratis_ditandai(): void
    {
        $flags = $this->flags("PT Contoh Energi (Persero) membuka rekrutmen.\nKirim lamaran ke rekrutmen.contohenergi@gmail.com.");

        $this->assertSame('Mengaku BUMN tetapi memakai email gratis', $flags[0]['flag'] ?? null);
        $this->assertStringContainsString('@gmail.com', $flags[0]['quote']);
    }

    public function test_email_gratis_tanpa_klaim_bumn_tidak_ditandai(): void
    {
        $this->assertSame([], $this->flags('CV Kecil Contoh. Kirim lamaran ke hrd.kecilcontoh@gmail.com.'));
    }

    public function test_bumn_dengan_email_resmi_tidak_ditandai(): void
    {
        $this->assertSame([], $this->flags('Rekrutmen Bersama BUMN. Pertanyaan ke rekrutmen@contoh.co.id.'));
    }

    public function test_lamaran_hanya_lewat_whatsapp(): void
    {
        $this->assertSame(
            [['flag' => 'Lamaran hanya lewat WhatsApp', 'quote' => 'Kirim CV via WhatsApp 0812-3456-7890.']],
            $this->flags('Dicari admin gudang. Kirim CV via WhatsApp 0812-3456-7890.'),
        );
        $this->assertSame([], $this->flags('Kirim CV via WA 0812-3456-7890 atau email hr@contoh.co.id.'));
        $this->assertSame([], $this->flags('Pertanyaan seputar lowongan bisa lewat WhatsApp 0812-3456-7890. Lamar di situs kami.'));
    }

    public function test_tanda_tidak_berulang(): void
    {
        $this->assertCount(1, $this->flags('Wajib membayar biaya pelatihan. Lalu membayar biaya seragam.'));
    }

    public function test_iklan_kosong(): void
    {
        $this->assertSame([], $this->flags(null));
        $this->assertSame([], $this->flags(''));
    }
}
