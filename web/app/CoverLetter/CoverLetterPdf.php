<?php

namespace App\CoverLetter;

use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Merender teks surat menjadi PDF A4.
 */
final class CoverLetterPdf
{
    /**
     * @return array{bytes: string, pages: int}
     */
    public function render(string $text): array
    {
        $pdf = Pdf::loadView('pdf.cover-letter', ['blocks' => LetterLayout::blocks(PdfText::stripInvisible($text))])
            ->setPaper('a4')
            ->setOption([
                // Teks surat bisa diedit pemilik: jangan pernah memuat file luar atau menjalankan kode.
                'isRemoteEnabled' => false,
                'isPhpEnabled' => false,
                'isJavascriptEnabled' => false,
                'chroot' => resource_path('views/pdf'),
            ]);

        $bytes = $pdf->output();

        return [
            'bytes' => $bytes,
            'pages' => $pdf->getDomPDF()->getCanvas()->get_page_count(),
        ];
    }

    /**
     * Jumlah halaman dan peringatan untuk teks yang akan diunduh (hasil pratinjau atau hasil edit).
     *
     * @return array{pages: int, warnings: list<string>}
     */
    public function inspect(string $text): array
    {
        $checked = $this->check($text);

        return ['pages' => $checked['pages'], 'warnings' => $checked['warnings']];
    }

    /**
     * Membuat PDF sekali sekaligus peringatannya (dipakai unduhan sekali klik dari halaman Lowongan).
     *
     * @return array{bytes: string, pages: int, warnings: list<string>}
     */
    public function check(string $text): array
    {
        ['bytes' => $bytes, 'pages' => $pages] = $this->render($text);
        $warnings = [];

        if ($pages > 1) {
            $warnings[] = 'Surat lebih dari satu halaman';
        }

        $unsupported = PdfText::unsupported($text);
        if ($unsupported !== []) {
            $warnings[] = 'Karakter berikut tidak bisa tampil di PDF dan akan menjadi "?": '.implode(' ', $unsupported);
        }

        return ['bytes' => $bytes, 'pages' => $pages, 'warnings' => $warnings];
    }
}
