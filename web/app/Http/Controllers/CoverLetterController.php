<?php

namespace App\Http\Controllers;

use App\Applications\LetterRecorder;
use App\CoverLetter\CoverLetterBuilder;
use App\CoverLetter\CoverLetterPdf;
use App\CoverLetter\LetterFormat;
use App\CoverLetter\MotivationCode;
use App\CoverLetter\RoleCode;
use App\Http\Requests\CoverLetterDownloadRequest;
use App\Http\Requests\CoverLetterMeasureRequest;
use App\Http\Requests\CoverLetterPreviewRequest;
use App\Http\Requests\CoverLetterTextRequest;
use App\Models\ProfileSnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Throwable;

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
            'motivations' => array_map(
                fn (MotivationCode $code) => ['code' => $code->value, 'label' => $code->label()],
                MotivationCode::cases(),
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

        $check = $pdf->inspect($draft->text);

        return response()->json([
            'text' => $draft->text,
            'paragraph' => $draft->paragraph->value,
            'motivation' => $draft->motivation?->value,
            // Versi teks untuk kolom isian, dan isi {alasan_tertarik} untuk tombol "Salin alasan + motivasi".
            'plain_text' => $draft->plainText,
            'reason_text' => $draft->reasonText,
            'warnings' => [...$draft->warnings, ...$check['warnings']],
            // Bagian peringatan yang bergantung pada teks; diukur ulang setelah teks diedit.
            'pdf_warnings' => $check['warnings'],
            'filename' => $draft->filename,
            'pages' => $check['pages'],
        ]);
    }

    /**
     * Mengukur ulang teks yang sudah diedit: jumlah halaman dan karakter yang tidak bisa tampil.
     */
    public function measure(CoverLetterMeasureRequest $request, CoverLetterPdf $pdf): JsonResponse
    {
        return response()->json($pdf->inspect($request->validated('text')));
    }

    /**
     * Mencatat versi teks yang baru disalin. Penyalinan sudah terjadi di browser, jadi kegagalan di sini
     * tidak membatalkan apa pun: galat dilaporkan ke log dan browser memberi tahu pemilik.
     */
    public function recordText(CoverLetterTextRequest $request, LetterRecorder $recorder): JsonResponse
    {
        $application = $recorder->recordText(
            $request->validated('company'),
            $request->validated('position'),
            $request->enum('format', LetterFormat::class),
            $request->validated('text'),
            $request->validated('source'),
            CarbonImmutable::now(config('lamaran.timezone')),
        );

        return response()->json(['application_id' => $application->id]);
    }

    public function pdf(CoverLetterDownloadRequest $request, CoverLetterPdf $pdf, LetterRecorder $recorder): Response
    {
        $filename = $request->validated('filename');
        $text = $request->validated('text');
        $bytes = $pdf->render($text)['bytes'];

        $company = $request->validated('company');
        $position = $request->validated('position');
        $format = $request->enum('format', LetterFormat::class);

        // Pencatatan lamaran tidak boleh menggagalkan unduhan: kalau gagal, PDF tetap dikirim dan kesalahannya dicatat di log.
        if ($company !== null && $position !== null && $format !== null) {
            try {
                $recorder->record(
                    $company,
                    $position,
                    $format,
                    $filename,
                    $text,
                    $request->validated('source'),
                    CarbonImmutable::now(config('lamaran.timezone')),
                );
            } catch (Throwable $e) {
                report($e);
            }
        }

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }
}
