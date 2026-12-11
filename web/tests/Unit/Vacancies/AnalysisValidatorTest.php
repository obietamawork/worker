<?php

namespace Tests\Unit\Vacancies;

use App\Vacancies\Analysis\AnalysisSchema;
use App\Vacancies\Analysis\AnalysisValidator;
use PHPUnit\Framework\TestCase;

class AnalysisValidatorTest extends TestCase
{
    private const AD = "PT Contoh membangun sistem pembayaran untuk 200 koperasi di Jawa Tengah.\n"
        ."Posisi: Programmer\nLokasi: Semarang\nGaji Rp5.000.000 per bulan\n"
        ."Kualifikasi:\n- S1 Teknik Elektro\n- IPK minimal 3,00\n- usia maksimal 25 tahun\n- pengalaman minimal 1 tahun\n- lulusan 2023-2025\n"
        ."Peserta wajib membayar biaya pelatihan Rp1.500.000.\nLamaran ditutup 20 Desember 2026.";

    /** @return array<string, mixed> */
    private function raw(array $overrides = []): array
    {
        return array_merge([
            'lokasi' => 'Semarang',
            'gaji' => 'Gaji Rp5.000.000 per bulan',
            'batas_waktu' => '2026-12-20',
            'batas_waktu_kutipan' => 'Lamaran ditutup 20 Desember 2026',
            'ipk_min' => 3.0,
            'usia_maks' => 25,
            'pengalaman_min_tahun' => 1,
            'lulus_dari' => 2023,
            'lulus_sampai' => 2025,
            'jurusan_diminta' => 'S1 Teknik Elektro',
            'jurusan_cocok' => 'tidak',
            'jurusan_alasan' => 'Pelamar lulusan Teknik Informatika, iklan meminta Teknik Elektro.',
            'tanda_penipuan' => [['tanda' => 'Diminta membayar biaya pelatihan', 'kutipan' => 'Peserta wajib membayar biaya pelatihan Rp1.500.000.']],
            'kategori_peran' => 'IT/AI',
            'skor' => 40,
            'alasan_skor' => 'Pelamar berpengalaman PHP dan MySQL.',
            'fakta_perusahaan' => 'PT Contoh membangun sistem pembayaran untuk 200 koperasi di Jawa Tengah',
            'kalimat_id' => 'Pengalaman saya membangun aplikasi absensi PHP/MySQL untuk 40 karyawan sejalan dengan sistem pembayaran PT Contoh untuk 200 koperasi.',
            'kalimat_en' => 'My experience building a PHP/MySQL attendance app for 40 employees fits the payment system PT Contoh builds for 200 cooperatives.',
        ], $overrides);
    }

    private function clean(array $overrides = [], string $ad = self::AD): array
    {
        return (new AnalysisValidator)->clean($this->raw($overrides), $ad);
    }

    public function test_schema_ketat_dan_lengkap(): void
    {
        $schema = AnalysisSchema::schema();

        $this->assertFalse($schema['additionalProperties']);
        $this->assertSame(array_keys($schema['properties']), $schema['required']);
        $this->assertEqualsCanonicalizing(array_keys($this->raw()), $schema['required']);
        $this->assertSame(AnalysisSchema::ROLES, $schema['properties']['kategori_peran']['enum']);
        $this->assertSame(['ya', 'tidak', 'ragu'], $schema['properties']['jurusan_cocok']['enum']);
    }

    public function test_nilai_sah_disimpan(): void
    {
        $result = $this->clean();

        $this->assertSame('Semarang', $result['location']);
        $this->assertSame('Gaji Rp5.000.000 per bulan', $result['salary']);
        $this->assertSame('2026-12-20', $result['deadline']);
        $this->assertSame(3.0, $result['ipk_min']);
        $this->assertSame(25, $result['age_max']);
        $this->assertSame(1, $result['experience_min']);
        $this->assertSame([2023, 2025], $result['grad_years']);
        $this->assertSame(['verdict' => 'tidak', 'quote' => 'S1 Teknik Elektro', 'reason' => 'Pelamar lulusan Teknik Informatika, iklan meminta Teknik Elektro.'], $result['major']);
        $this->assertSame([['flag' => 'Diminta membayar biaya pelatihan', 'quote' => 'Peserta wajib membayar biaya pelatihan Rp1.500.000.']], $result['scam']);
        $this->assertSame('IT/AI', $result['role']);
        $this->assertSame(40, $result['score']);
        $this->assertSame('Pelamar berpengalaman PHP dan MySQL.', $result['score_reason']);
        $this->assertSame('PT Contoh membangun sistem pembayaran untuk 200 koperasi di Jawa Tengah', $result['company_fact']);
        $this->assertStringStartsWith('Pengalaman saya', $result['sentence_id']);
        $this->assertStringStartsWith('My experience', $result['sentence_en']);
    }

    public function test_kutipan_beda_spasi_huruf_dan_tanda_kutip_tetap_diterima(): void
    {
        $result = $this->clean(['lokasi' => '"semarang"', 'gaji' => "Gaji  Rp5.000.000\nper bulan."]);

        $this->assertSame('Semarang', $result['location']);
        $this->assertSame('Gaji Rp5.000.000 per bulan', $result['salary']);
    }

    public function test_kutipan_parafrasa_dibuang(): void
    {
        $result = $this->clean([
            'lokasi' => 'Kota Semarang, Jawa Tengah',
            'gaji' => 'Rp5 juta',
            'fakta_perusahaan' => 'Perusahaan ini membangun sistem pembayaran',
        ]);

        $this->assertNull($result['location']);
        $this->assertNull($result['salary']);
        $this->assertNull($result['company_fact']);
        $this->assertNull($result['sentence_id']);
        $this->assertNull($result['sentence_en']);
    }

    public function test_kutipan_terlalu_pendek_dibuang(): void
    {
        $this->assertNull($this->clean(['lokasi' => 'Se'])['location']);
    }

    public function test_jurusan_tidak_tanpa_kutipan_sah_menjadi_ragu(): void
    {
        $result = $this->clean(['jurusan_diminta' => 'Electrical Engineering']);

        $this->assertSame('ragu', $result['major']['verdict']);
        $this->assertNull($result['major']['quote']);
    }

    public function test_putusan_jurusan_tidak_dikenal_menjadi_ragu(): void
    {
        $this->assertSame('ragu', $this->clean(['jurusan_cocok' => 'mungkin'])['major']['verdict']);
    }

    public function test_angka_yang_tidak_tertulis_di_iklan_dibuang(): void
    {
        $result = $this->clean(['ipk_min' => 3.5, 'usia_maks' => 30, 'pengalaman_min_tahun' => 2, 'lulus_dari' => 2020]);

        $this->assertNull($result['ipk_min']);
        $this->assertNull($result['age_max']);
        $this->assertNull($result['experience_min']);
        $this->assertNull($result['grad_years']);
    }

    public function test_angka_di_luar_rentang_dibuang(): void
    {
        $ad = self::AD."\nIPK 5,00 dan usia 99 tahun.";

        $result = $this->clean(['ipk_min' => 5.0, 'usia_maks' => 99], $ad);

        $this->assertNull($result['ipk_min']);
        $this->assertNull($result['age_max']);
    }

    public function test_ipk_tertulis_dengan_titik_atau_satu_desimal(): void
    {
        $this->assertSame(2.75, $this->clean(['ipk_min' => 2.75], "IPK minimal 2.75\n")['ipk_min']);
        $this->assertSame(3.5, $this->clean(['ipk_min' => 3.5], "GPA min 3,5\n")['ipk_min']);
    }

    public function test_pengalaman_nol_perlu_kata_lulusan_baru(): void
    {
        $this->assertNull($this->clean(['pengalaman_min_tahun' => 0])['experience_min']);
        $this->assertSame(0, $this->clean(['pengalaman_min_tahun' => 0], self::AD."\nFresh graduate dipersilakan melamar.")['experience_min']);
    }

    public function test_tahun_lulus_satu_sisi_menjadi_rentang_terbuka(): void
    {
        $this->assertSame([2023, 9999], $this->clean(['lulus_sampai' => null])['grad_years']);
        $this->assertSame([1900, 2025], $this->clean(['lulus_dari' => null])['grad_years']);
        $this->assertNull($this->clean(['lulus_dari' => null, 'lulus_sampai' => null])['grad_years']);
        $this->assertNull($this->clean(['lulus_dari' => 2025, 'lulus_sampai' => 2023])['grad_years']);
    }

    public function test_batas_waktu_tidak_sah_dibuang(): void
    {
        $this->assertNull($this->clean(['batas_waktu' => '2026-02-30'])['deadline']);
        $this->assertNull($this->clean(['batas_waktu' => '20 Desember 2026'])['deadline']);
        $this->assertNull($this->clean(['batas_waktu' => '2026-12-21'])['deadline']);
        $this->assertNull($this->clean(['batas_waktu_kutipan' => 'ditutup akhir Desember'])['deadline']);
        $this->assertNull($this->clean(['batas_waktu_kutipan' => null])['deadline']);
    }

    public function test_skor_dan_kategori_dirapikan(): void
    {
        $this->assertSame(100, $this->clean(['skor' => 150])['score']);
        $this->assertSame(0, $this->clean(['skor' => -3])['score']);
        $this->assertNull($this->clean(['skor' => 'tinggi'])['score']);
        $this->assertSame('Lainnya', $this->clean(['kategori_peran' => 'Data'])['role']);
    }

    public function test_tanda_penipuan_perlu_kutipan_dan_maksimal_lima(): void
    {
        $quotes = ['Semarang', 'Gaji Rp5.000.000 per bulan', 'S1 Teknik Elektro', 'IPK minimal 3,00', 'usia maksimal 25 tahun', 'pengalaman minimal 1 tahun'];
        $flags = array_map(fn ($quote) => ['tanda' => 'Mencurigakan', 'kutipan' => $quote], $quotes);
        array_unshift(
            $flags,
            ['tanda' => 'Biaya pelatihan', 'kutipan' => 'wajib membayar biaya pelatihan'],
            ['tanda' => 'Biaya lagi', 'kutipan' => 'Wajib membayar biaya pelatihan.'],
            ['tanda' => 'Gaji terlalu tinggi', 'kutipan' => 'Gaji Rp50.000.000 per bulan'],
            ['tanda' => '', 'kutipan' => 'Lokasi: Semarang'],
            'bukan objek',
        );

        $scam = $this->clean(['tanda_penipuan' => $flags])['scam'];

        $this->assertCount(5, $scam);
        $this->assertSame(['flag' => 'Biaya pelatihan', 'quote' => 'wajib membayar biaya pelatihan'], $scam[0]);
        $this->assertSame('Semarang', $scam[1]['quote']);
    }

    public function test_kalimat_dengan_isian_atau_url_dibuang(): void
    {
        $result = $this->clean(['kalimat_id' => 'Saya tertarik karena {alasan}.', 'kalimat_en' => 'See https://contoh.test for my work.']);

        $this->assertNull($result['sentence_id']);
        $this->assertNull($result['sentence_en']);
    }

    public function test_kalimat_terlalu_panjang_dibuang(): void
    {
        $this->assertNull($this->clean(['kalimat_id' => str_repeat('kata ', 100)])['sentence_id']);
    }

    public function test_fakta_perusahaan_berisi_kalimat_rekrutmen_dibuang(): void
    {
        foreach ([
            'Contoh Soft, a leading software solutions provider, is seeking a Senior Full Stack Developer to join our team',
            'PT Contoh seeks an entry-level software professional to drive full software development tasks',
            'PT Contoh sedang mencari seorang Programmer untuk tim di Semarang',
            'Dibutuhkan segera Programmer untuk koperasi di Jawa Tengah',
        ] as $lead) {
            $result = $this->clean(['fakta_perusahaan' => $lead], $lead."\n".self::AD);

            $this->assertNull($result['company_fact'], $lead);
            $this->assertNull($result['sentence_id'], $lead);
        }
    }

    public function test_fakta_perusahaan_terlalu_panjang_dibuang_beserta_kalimatnya(): void
    {
        $lead = 'PT Contoh, penyedia solusi perangkat lunak terkemuka, mencari Programmer untuk merancang, membangun, menguji, '
            .'dan memelihara aplikasi perusahaan di seluruh siklus pengembangan bersama tim lintas fungsi di Semarang.';

        $result = $this->clean(['fakta_perusahaan' => $lead], $lead.'
'.self::AD);

        $this->assertGreaterThan(200, mb_strlen($lead));
        $this->assertNull($result['company_fact']);
        $this->assertNull($result['sentence_id']);
        $this->assertNull($result['sentence_en']);
    }

    public function test_jawaban_tanpa_kunci_tidak_galat(): void
    {
        $result = (new AnalysisValidator)->clean([], self::AD);

        $this->assertNull($result['location']);
        $this->assertSame(['verdict' => 'ragu', 'quote' => null, 'reason' => ''], $result['major']);
        $this->assertSame([], $result['scam']);
        $this->assertSame('Lainnya', $result['role']);
        $this->assertNull($result['score']);
    }

    public function test_batas_waktu_harus_cocok_tanggal_bulan_dan_tahun(): void
    {
        $this->assertNull($this->clean(['batas_waktu' => '2026-11-20'])['deadline']);
        $this->assertNull($this->clean(['batas_waktu' => '2025-12-20'])['deadline']);

        $twoDates = self::AD."\nDibuka 1 Desember sampai 20 Desember 2026.";
        $this->assertNull($this->clean(['batas_waktu' => '2026-12-01', 'batas_waktu_kutipan' => 'Dibuka 1 Desember sampai 20 Desember 2026'], $twoDates)['deadline']);

        $numeric = self::AD."\nDeadline: 20/12/2026";
        $this->assertSame('2026-12-20', $this->clean(['batas_waktu_kutipan' => 'Deadline: 20/12/2026'], $numeric)['deadline']);
    }

    public function test_batas_waktu_tanpa_tahun_diturunkan_dari_tanggal_iklan(): void
    {
        $ad = "Lamaran paling lambat 20 Desember.\nKirim sebelum 5 Januari.";
        $validator = new AnalysisValidator;
        $december = $this->raw(['batas_waktu' => '2024-12-20', 'batas_waktu_kutipan' => 'paling lambat 20 Desember']);
        $january = $this->raw(['batas_waktu' => '2026-01-05', 'batas_waktu_kutipan' => 'Kirim sebelum 5 Januari']);

        $this->assertSame('2026-12-20', $validator->clean($december, $ad, '2026-11-25')['deadline']);
        $this->assertSame('2027-01-05', $validator->clean($january, $ad, '2026-12-11')['deadline']);
        $this->assertNull($validator->clean($december, $ad)['deadline']);
    }

    public function test_jurusan_tidak_perlu_kutipan_tentang_pendidikan(): void
    {
        $ad = self::AD."\nMenguasai Java/Spring backend and React frontend.";

        $skills = $this->clean(['jurusan_diminta' => 'Java/Spring backend and React frontend', 'jurusan_cocok' => 'tidak'], $ad);

        $this->assertSame('ragu', $skills['major']['verdict']);
        $this->assertSame('tidak', $this->clean()['major']['verdict']);
    }

    public function test_kalimat_dengan_kurung_siku_dibuang(): void
    {
        $this->assertNull($this->clean(['kalimat_id' => 'Saya [nama] tertarik bergabung dengan PT Contoh.'])['sentence_id']);
    }

    public function test_alasan_panjang_dipotong_di_batas_kata(): void
    {
        $reason = $this->clean(['alasan_skor' => str_repeat('kata ', 80)])['score_reason'];

        $this->assertLessThanOrEqual(300, mb_strlen($reason));
        $this->assertStringEndsWith('kata…', $reason);
    }
}
