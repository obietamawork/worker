<?php

namespace Tests\Unit\Cv;

use App\Cv\CvText;
use PHPUnit\Framework\TestCase;

class CvTextTest extends TestCase
{
    public function test_teks_di_escape_dan_hanya_tebal_yang_dikenali(): void
    {
        $this->assertSame(
            '<strong>A &amp; B</strong> &lt;script&gt;x&lt;/script&gt; Connect&#039;in – &#039;Aisyiyah *miring*',
            (string) CvText::html("**A & B** <script>x</script> Connect'in – 'Aisyiyah *miring*"),
        );
    }

    public function test_tebal_tidak_bisa_menyelipkan_html(): void
    {
        $this->assertSame(
            '<strong>&lt;img src=x&gt;</strong> dan <strong>B</strong>',
            (string) CvText::html('**<img src=x>** dan **B**'),
        );
    }

    public function test_kontak_menjadi_tautan(): void
    {
        $this->assertSame(
            '<a href="mailto:budi.contoh@example.com">budi.contoh@example.com</a>',
            (string) CvText::contact('budi.contoh@example.com'),
        );
        $this->assertSame(
            '<a href="https://github.com/budicontoh">github.com/budicontoh</a>',
            (string) CvText::contact('github.com/budicontoh'),
        );
        $this->assertSame(
            '<a href="https://linkedin.com/in/budi-contoh">linkedin.com/in/budi-contoh</a>',
            (string) CvText::contact('linkedin.com/in/budi-contoh'),
        );
        $this->assertSame('+62 800-0000-0000', (string) CvText::contact('+62 800-0000-0000'));
        $this->assertSame('A &amp; B', (string) CvText::contact('A & B'));
    }
}
