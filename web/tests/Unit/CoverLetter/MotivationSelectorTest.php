<?php

namespace Tests\Unit\CoverLetter;

use App\CoverLetter\MotivationCode;
use App\CoverLetter\MotivationSelector;
use PHPUnit\Framework\TestCase;

class MotivationSelectorTest extends TestCase
{
    private MotivationSelector $s;

    protected function setUp(): void
    {
        $this->s = new MotivationSelector;
    }

    public function test_judul_posisi_menentukan_motivasi(): void
    {
        $expected = [
            'Backend Developer' => MotivationCode::M1,
            'Staff IT' => MotivationCode::M1,
            'AI Engineer' => MotivationCode::M2,
            'Solutions Engineer' => MotivationCode::M3,
            'Sales Engineer' => MotivationCode::M3,
            'Pre-Sales Engineer' => MotivationCode::M3,
            'Business Development Engineer' => MotivationCode::M4,
            'Business Development Executive' => MotivationCode::M4,
            'Sales Executive' => MotivationCode::M5,
            'Account Executive' => MotivationCode::M5,
            'Management Trainee' => MotivationCode::M6,
            'MT Program' => MotivationCode::M6,
            'R&D Engineer' => MotivationCode::M7,
            'Research and Development Staff' => MotivationCode::M7,
            'AI Research Engineer' => MotivationCode::M7,
        ];

        foreach ($expected as $position => $code) {
            $this->assertSame($code, $this->s->select($position, null), $position);
        }
    }

    public function test_judul_developer_tidak_terpengaruh_kata_sambil_lalu_di_iklan(): void
    {
        $this->assertSame(MotivationCode::M1, $this->s->select('Web Developer', 'Bekerja sama dengan tim sales; memakai tools AI'));
    }

    public function test_teks_iklan_dipakai_kalau_judul_tidak_cocok(): void
    {
        $this->assertSame(MotivationCode::M2, $this->s->select('Staff IT', 'Membangun chatbot berbasis LLM'));
        $this->assertSame(MotivationCode::M6, $this->s->select('Staff', 'Program Management Trainee 2027'));
        $this->assertSame(MotivationCode::M1, $this->s->select('Staff IT', null));
    }

    public function test_kata_riset_di_teks_iklan_tidak_memilih_rnd(): void
    {
        $this->assertSame(MotivationCode::M5, $this->s->select('Staff Marketing', 'Melakukan riset pasar dan mendukung tim sales.'));
        $this->assertSame(MotivationCode::M1, $this->s->select('Staff IT', 'Ikut riset teknologi baru untuk produk perusahaan.'));
    }
}
