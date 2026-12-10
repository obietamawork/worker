<?php

namespace App\Cv;

use App\Profile\Profile;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\File;

/**
 * Menyusun CV atau Resume menjadi PDF A4 dari snapshot profil.
 */
final class CvPdf
{
    public function html(Profile $profile, CvKind $kind, CvLanguage $language, CvVariant $variant): string
    {
        return view('pdf.cv', [
            'doc' => CvLayout::apply($profile->cv($language), $variant),
            'kind' => $kind,
            'photo' => $kind->withPhoto() ? $profile->cvPhotoDataUri() : null,
            'fontDir' => resource_path('fonts/source-sans-3'),
        ])->render();
    }

    /**
     * @return array{bytes: string, pages: int}
     */
    public function render(Profile $profile, CvKind $kind, CvLanguage $language, CvVariant $variant): array
    {
        // dompdf menyimpan metrik huruf Source Sans 3 di sini saat pertama kali dipakai.
        File::ensureDirectoryExists(storage_path('fonts'));

        $pdf = Pdf::loadHTML($this->html($profile, $kind, $language, $variant))
            ->setPaper('a4')
            ->setOption([
                // Isi CV berasal dari markdown pemilik: jangan pernah memuat file luar atau menjalankan kode.
                'isRemoteEnabled' => false,
                'isPhpEnabled' => false,
                'isJavascriptEnabled' => false,
                'chroot' => [resource_path('views/pdf'), resource_path('fonts')],
            ]);

        $bytes = $pdf->output();

        return [
            'bytes' => $bytes,
            'pages' => $pdf->getDomPDF()->getCanvas()->get_page_count(),
        ];
    }

    /** Misalnya CV_Budi_Contoh_ID.pdf. Versi tidak disebut, karena perekrut ikut melihat nama file. */
    public function fileName(Profile $profile, CvKind $kind, CvLanguage $language): string
    {
        $name = trim((string) preg_replace('/[^\pL\pN-]+/u', '_', $profile->cv($language)['name']), '_');

        return $kind->filePrefix().'_'.$name.'_'.$language->label().'.pdf';
    }
}
