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
        $pdf = Pdf::loadView('pdf.cover-letter', ['blocks' => LetterLayout::blocks($text)])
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
}
