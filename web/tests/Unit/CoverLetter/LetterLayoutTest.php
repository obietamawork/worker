<?php

namespace Tests\Unit\CoverLetter;

use App\CoverLetter\LetterLayout;
use PHPUnit\Framework\TestCase;

class LetterLayoutTest extends TestCase
{
    public function test_baris_label_berurutan_menjadi_tabel(): void
    {
        $b = LetterLayout::blocks("Perihal  : Lamaran\nLampiran : 2 berkas\n\nSaya terbiasa: menguji kode.");

        $this->assertSame('table', $b[0]['type']);
        $this->assertSame(['Perihal', 'Lamaran'], $b[0]['rows'][0]);
        $this->assertSame(['Lampiran', '2 berkas'], $b[0]['rows'][1]);
        // "terbiasa:" tanpa spasi sebelum titik dua bukan baris label.
        $this->assertSame('para', $b[1]['type']);
        $this->assertSame(['Saya terbiasa: menguji kode.'], $b[1]['lines']);
    }

    public function test_baris_baru_tunggal_dalam_blok_dipertahankan(): void
    {
        $b = LetterLayout::blocks("Yth. Bapak/Ibu HRD\nPT Maju Jaya\nJl. Industri 5");

        $this->assertSame([['type' => 'para', 'lines' => ['Yth. Bapak/Ibu HRD', 'PT Maju Jaya', 'Jl. Industri 5']]], $b);
    }

    public function test_tabel_dan_paragraf_dalam_satu_blok_dipisah(): void
    {
        $b = LetterLayout::blocks("Berikut data diri saya:\nNama   : Budi\nAlamat : Klaten");

        $this->assertSame(['para', 'table'], array_column($b, 'type'));
        $this->assertSame([['Nama', 'Budi'], ['Alamat', 'Klaten']], $b[1]['rows']);
    }

    public function test_baris_kosong_berlebih_menjadi_ruang(): void
    {
        $g = LetterLayout::blocks("Hormat saya,\n\n\n\nBudi Contoh");

        $this->assertSame(['para', 'gap', 'para'], array_column($g, 'type'));
        $this->assertSame(2, $g[1]['lines']);
    }

    public function test_akhiran_baris_windows(): void
    {
        $this->assertSame(
            LetterLayout::blocks("A\n\nB  : c"),
            LetterLayout::blocks("A\r\n\r\nB  : c"),
        );
    }
}
