<?php

namespace Tests\Unit\CoverLetter;

use App\CoverLetter\PdfText;
use PHPUnit\Framework\TestCase;

class PdfTextTest extends TestCase
{
    public function test_karakter_tak_terlihat_dibuang(): void
    {
        $this->assertSame('PT Maju', PdfText::stripInvisible("PT\u{200B} \u{FEFF}Maju\u{200D}\u{2060}"));
    }

    public function test_karakter_di_luar_font_pdf_terdeteksi(): void
    {
        $this->assertSame(['≥', 'ā', '✓', '株'], PdfText::unsupported("PT ≥ ā ✓ é — … € “kutip” 株 ≥\n\t"));
    }

    public function test_teks_biasa_aman(): void
    {
        $this->assertSame([], PdfText::unsupported("Café Rp15 juta — “OK” … € 100%\nBaris baru"));
    }
}
