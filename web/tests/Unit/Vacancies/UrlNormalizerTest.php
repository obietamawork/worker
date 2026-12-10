<?php

namespace Tests\Unit\Vacancies;

use App\Vacancies\Fetch\UrlNormalizer;
use PHPUnit\Framework\TestCase;

class UrlNormalizerTest extends TestCase
{
    public function test_normalisasi(): void
    {
        $this->assertSame('https://career.djarum.com/jobs?id=5', UrlNormalizer::normalize('HTTPS://Career.Djarum.com/jobs/?utm_source=x&id=5#top'));
        $this->assertSame('https://a.com', UrlNormalizer::normalize('https://a.com/'));
        $this->assertSame('https://a.com/x?b=2&a=1', UrlNormalizer::normalize('https://a.com/x?b=2&gclid=z&a=1&fbclid=y'));
    }

    public function test_url_tidak_valid(): void
    {
        $this->assertNull(UrlNormalizer::normalize('ftp://a.com/x'));
        $this->assertNull(UrlNormalizer::normalize('bukan url'));
        $this->assertNull(UrlNormalizer::normalize('mailto:hrd@contoh.test'));
    }

    public function test_halaman_daftar(): void
    {
        $this->assertTrue(UrlNormalizer::looksLikeListing('https://id.indeed.com/q-programmer-jobs.html'));
        $this->assertTrue(UrlNormalizer::looksLikeListing('https://x.com/search?q=a'));
        $this->assertTrue(UrlNormalizer::looksLikeListing('https://lowonganesia.com/loker-di/semarang'));
        $this->assertTrue(UrlNormalizer::looksLikeListing('https://karirnesia.id/kategori/it'));
        $this->assertTrue(UrlNormalizer::looksLikeListing('https://contoh.test/lowongan?q=sales'));
        $this->assertTrue(UrlNormalizer::looksLikeListing('https://careers.ukirama.com/departments/sales'));
        $this->assertFalse(UrlNormalizer::looksLikeListing('https://career.djarum.com/jobs/139/show'));
    }
}
