<?php

namespace App\Http\Controllers;

use App\CoverLetter\CoverLetterBuilder;
use App\CoverLetter\CoverLetterPdf;
use App\CoverLetter\RoleCode;
use App\Http\Requests\CoverLetterDownloadRequest;
use App\Http\Requests\CoverLetterPreviewRequest;
use App\Models\ProfileSnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class CoverLetterController extends Controller
{
    public function create(): InertiaResponse
    {
        $profile = ProfileSnapshot::current();

        return Inertia::render('CoverLetter/Create', [
            'profileReady' => $profile !== null,
            'attachments' => $profile?->availableAttachments() ?? [],
            'paragraphs' => array_map(
                fn (RoleCode $code) => ['code' => $code->value, 'label' => $code->label()],
                RoleCode::cases(),
            ),
            'defaults' => ['recipient' => config('lamaran.default_recipient')],
        ]);
    }

    public function preview(CoverLetterPreviewRequest $request, CoverLetterBuilder $builder, CoverLetterPdf $pdf): JsonResponse
    {
        $draft = $builder->build(
            $request->toInput(),
            $request->profile(),
            CarbonImmutable::now(config('lamaran.timezone')),
        );

        $pages = $pdf->render($draft->text)['pages'];
        $warnings = $draft->warnings;
        if ($pages > 1) {
            $warnings[] = 'Surat lebih dari satu halaman';
        }

        return response()->json([
            'text' => $draft->text,
            'paragraph' => $draft->paragraph->value,
            'warnings' => $warnings,
            'filename' => $draft->filename,
            'pages' => $pages,
        ]);
    }

    public function pdf(CoverLetterDownloadRequest $request, CoverLetterPdf $pdf): Response
    {
        $filename = $request->validated('filename');

        return response($pdf->render($request->validated('text'))['bytes'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }
}
