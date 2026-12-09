<?php

namespace Tests\Unit\Profile;

use App\Profile\IndonesianDate;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class IndonesianDateTest extends TestCase
{
    public function test_membaca_tanggal_huruf_kecil_dengan_nol_dan_kurung_siku(): void
    {
        $this->assertSame('2028-05-09', IndonesianDate::parse('[09 mei 2028]')->toDateString());
    }

    public function test_membaca_tanggal_biasa(): void
    {
        $this->assertSame('2001-07-23', IndonesianDate::parse('23 Juli 2001')->toDateString());
        $this->assertSame('2026-12-10', IndonesianDate::parse('  10   DESEMBER 2026 ')->toDateString());
    }

    public function test_teks_bukan_tanggal_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);

        IndonesianDate::parse('besok');
    }

    public function test_tanggal_mustahil_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);

        IndonesianDate::parse('31 Februari 2026');
    }
}
