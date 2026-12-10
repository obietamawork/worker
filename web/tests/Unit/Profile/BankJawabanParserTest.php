<?php

namespace Tests\Unit\Profile;

use App\Profile\Parsing\BankJawabanParser;
use App\Profile\Parsing\ProfileParseException;
use PHPUnit\Framework\TestCase;
use Tests\Concerns\ReadsProfileFixtures;

class BankJawabanParserTest extends TestCase
{
    use ReadsProfileFixtures;

    public function test_membaca_kategori_entri_dan_isian_pendek(): void
    {
        $bank = (new BankJawabanParser)->parse($this->fixture('BankJawaban.md'));

        $this->assertSame(['Data diri', 'Pengalaman', 'Pertanyaan umum'], array_column($bank, 'name'));
        $this->assertNull($bank[0]['groups'][0]['name']);
        $this->assertSame(
            ['label' => 'Nama lengkap', 'id' => 'Budi Contoh', 'en' => null, 'long' => false, 'limit' => null, 'pending' => false],
            $bank[0]['groups'][0]['items'][0],
        );
        $this->assertSame('Toko Contoh', $bank[1]['groups'][0]['name']);
        $this->assertSame('Owner', $bank[1]['groups'][0]['items'][0]['en']);
    }

    public function test_teks_panjang_dua_bahasa_digabung_dengan_batas_karakter(): void
    {
        $items = (new BankJawabanParser)->parse($this->fixture('BankJawaban.md'))[1]['groups'][0]['items'];

        $this->assertSame(['Jabatan', 'Mulai', 'Selesai', 'Deskripsi pendek'], array_column($items, 'label'));
        $this->assertSame(
            ['label' => 'Deskripsi pendek', 'id' => 'Mengelola toko daring kecil.', 'en' => 'Ran a small online store.', 'long' => true, 'limit' => 300, 'pending' => false],
            $items[3],
        );
    }

    public function test_teks_panjang_dirapikan(): void
    {
        $bank = (new BankJawabanParser)->parse("## A\n\n#### T\n\nBaris **satu**.   \nBaris dua.\n\n\n\nBaris tiga.\n");
        $this->assertSame("Baris satu.\nBaris dua.\n\nBaris tiga.", $bank[0]['groups'][0]['items'][0]['id']);

        $lf = (new BankJawabanParser)->parse($this->fixture('BankJawaban.md'));
        $crlf = (new BankJawabanParser)->parse(str_replace("\n", "\r\n", $this->fixture('BankJawaban.md')));
        $this->assertSame($lf, $crlf);
        $this->assertSame("Paragraf pertama.\n\nParagraf kedua.", $lf[2]['groups'][0]['items'][0]['id']);
    }

    public function test_penanda_isi_sendiri_dan_isian_kosong_belum_diisi(): void
    {
        $bank = (new BankJawabanParser)->parse($this->fixture('BankJawaban.md'));

        $linkedin = $bank[0]['groups'][0]['items'][3];
        $this->assertTrue($linkedin['pending']);
        $this->assertNull($linkedin['id']);

        $gaji = $bank[2]['groups'][0]['items'][1];
        $this->assertSame(['Ekspektasi gaji', true, 'angka per bulan', null], [$gaji['label'], $gaji['pending'], $gaji['id'], $gaji['en']]);
    }

    public function test_catatan_kutipan_dan_pembuka_diabaikan(): void
    {
        $bank = (new BankJawabanParser)->parse($this->fixture('BankJawaban.md'));

        $this->assertSame(['Ceritakan tentang diri Anda', 'Ekspektasi gaji'], array_column($bank[2]['groups'][0]['items'], 'label'));
    }

    public function test_kesalahan_format_dilaporkan_sekaligus_dengan_nomor_baris(): void
    {
        $md = "## Data diri\n\n| Nama | Isi |\n|---|---|\n| X | Y |\n\nTeks lepas di sini\n\n## Lain\n\n"
            ."| Isian | ID | EN |\n|---|---|---|\n| A | 1 | |\n| A | 2 | |\n| B | 1 | 2 | 3 |\n";

        try {
            (new BankJawabanParser)->parse($md);
            $this->fail('ProfileParseException tidak dilempar');
        } catch (ProfileParseException $e) {
            $p = $e->problems();
            $this->assertCount(4, $p);
            $this->assertStringContainsString('BankJawaban.md baris 3: judul kolom tabel harus "Isian | ID | EN"', $p[0]);
            $this->assertStringContainsString('BankJawaban.md baris 7: teks di luar tabel atau teks panjang: "Teks lepas di sini"', $p[1]);
            $this->assertStringContainsString('BankJawaban.md baris 14: isian "A" muncul dua kali di "Lain"', $p[2]);
            $this->assertStringContainsString('BankJawaban.md baris 15: baris tabel harus 3 kolom', $p[3]);
        }
    }

    public function test_penanda_isi_sendiri_yang_bukan_seluruh_isi_ditolak(): void
    {
        $md = "## Umum\n\n#### Mulai kerja (ID)\nSaya bisa mulai bekerja pada [ISI SENDIRI: tanggal].\n\n"
            ."| Isian | ID | EN |\n|---|---|---|\n| Gaji | [ISI SENDIRI: angka] per bulan | |\n| Domisili | Klaten | isi sendiri: kota |\n";

        try {
            (new BankJawabanParser)->parse($md);
            $this->fail('ProfileParseException tidak dilempar');
        } catch (ProfileParseException $e) {
            $this->assertSame([
                'BankJawaban.md baris 3: penanda ISI SENDIRI harus menjadi seluruh isi, misalnya "[ISI SENDIRI: petunjuk]"',
                'BankJawaban.md baris 8: penanda ISI SENDIRI harus menjadi seluruh isi, misalnya "[ISI SENDIRI: petunjuk]"',
                'BankJawaban.md baris 9: penanda ISI SENDIRI harus menjadi seluruh isi, misalnya "[ISI SENDIRI: petunjuk]"',
            ], $e->problems());
        }
    }

    public function test_penanda_isi_sendiri_dua_baris_tetap_belum_diisi(): void
    {
        $item = (new BankJawabanParser)->parse("## Umum\n\n#### Mulai kerja (ID)\n[ISI SENDIRI: tanggal\nyang pasti]\n")[0]['groups'][0]['items'][0];

        $this->assertTrue($item['pending']);
        $this->assertSame("tanggal\nyang pasti", $item['id']);
    }

    public function test_dokumen_tanpa_kategori_ditolak(): void
    {
        $this->expectException(ProfileParseException::class);
        (new BankJawabanParser)->parse("# Bank Jawaban\n\nBelum ada isi.\n");
    }
}
