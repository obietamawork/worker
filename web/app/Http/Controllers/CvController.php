<?php

namespace App\Http\Controllers;

use App\Cv\CvKind;
use App\Cv\CvLanguage;
use App\Cv\CvPdf;
use App\Cv\CvVariant;
use App\Models\ProfileSnapshot;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;

class CvController extends Controller
{
    /** GET /dokumen/{kind}/{lang}?versi=teknologi|bisnis: unduhan PDF dari snapshot profil terbaru. */
    public function download(Request $request, string $kind, string $lang, CvPdf $pdf): HttpResponse
    {
        $versi = $request->query('versi', CvVariant::Technology->value);

        $kindCase = CvKind::tryFrom($kind);
        $language = CvLanguage::tryFrom($lang);
        $variant = is_string($versi) ? CvVariant::tryFrom($versi) : null;

        abort_if($kindCase === null || $language === null || $variant === null, 404);

        $profile = ProfileSnapshot::current();

        abort_if($profile === null || ! $profile->hasCv(), 404);

        return response($pdf->render($profile, $kindCase, $language, $variant)['bytes'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$pdf->fileName($profile, $kindCase, $language).'"',
        ]);
    }
}
