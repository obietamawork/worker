<?php

namespace Tests\Unit\Vacancies;

use App\Vacancies\Fetch\RobotsTxt;
use PHPUnit\Framework\TestCase;

class RobotsTxtTest extends TestCase
{
    public function test_disallow_awalan(): void
    {
        $robots = RobotsTxt::fromText("User-agent: *\nDisallow: /private\n");

        $this->assertFalse($robots->allows('/private/a'));
        $this->assertTrue($robots->allows('/public'));
    }

    public function test_allow_yang_lebih_panjang_menang(): void
    {
        $robots = RobotsTxt::fromText("User-agent: *\nDisallow: /private\nAllow: /private/ok\n");

        $this->assertTrue($robots->allows('/private/ok/1'));
        $this->assertFalse($robots->allows('/private/no'));
    }

    public function test_grup_agen_lain_diabaikan(): void
    {
        $robots = RobotsTxt::fromText("User-agent: Googlebot\nDisallow: /\n\nUser-agent: *\nDisallow: /admin\n");

        $this->assertTrue($robots->allows('/jobs'));
        $this->assertFalse($robots->allows('/admin/x'));

        $this->assertTrue(RobotsTxt::fromText("User-agent: Googlebot\nDisallow: /\n")->allows('/jobs'));
    }

    public function test_wildcard_dan_akhir(): void
    {
        $robots = RobotsTxt::fromText("User-agent: *\nDisallow: /*.pdf$\n");

        $this->assertFalse($robots->allows('/a/b.pdf'));
        $this->assertTrue($robots->allows('/a/b.pdf?x=1'));
    }

    public function test_disallow_kosong_dan_komentar(): void
    {
        $this->assertTrue(RobotsTxt::fromText("# komentar\nUser-agent: *\nDisallow:\n")->allows('/apa/saja'));
        $this->assertFalse(RobotsTxt::fromText("User-agent: *\nDisallow: / # semua\n")->allows('/jobs'));
    }
}
