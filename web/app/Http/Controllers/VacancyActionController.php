<?php

namespace App\Http\Controllers;

use App\Applications\LetterRecorder;
use App\Models\ProfileSnapshot;
use App\Models\Vacancy;
use App\Vacancies\QuickLetter;
use App\Vacancies\VacancyApplications;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use InvalidArgumentException;
use Throwable;

/** Aksi cepat di baris lowongan: surat sekali klik dan tandai Dilamar. */
class VacancyActionController extends Controller
{
    public function letter(Vacancy $vacancy, QuickLetter $quick, LetterRecorder $recorder): Response|JsonResponse
    {
        $open = '/cover-letter?lowongan='.$vacancy->id;
        $profile = ProfileSnapshot::current();
        if ($profile === null) {
            return response()->json(['open' => $open, 'reason' => 'Impor profil dulu di Pengaturan.']);
        }

        $today = $this->today();
        $attempt = $quick->attempt($vacancy, $profile, $today);
        if (! $attempt['download'] || $attempt['draft'] === null || $attempt['pdf'] === null) {
            return response()->json(['open' => $open, 'reason' => $attempt['reason']]);
        }

        $draft = $attempt['draft'];
        $input = $quick->input($vacancy, $profile);

        // Sama seperti unduhan dari form: pencatatan lamaran tidak boleh menggagalkan unduhan.
        try {
            $recorder->record($input->company, $input->position, $input->format, $draft->filename, $draft->text, $input->source, $today, $vacancy);
        } catch (Throwable $e) {
            report($e);
        }

        return response($attempt['pdf']['bytes'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$draft->filename.'"',
        ]);
    }

    public function applied(Vacancy $vacancy, VacancyApplications $applications): RedirectResponse
    {
        try {
            $applications->markApplied($vacancy, $this->today());
        } catch (InvalidArgumentException $e) {
            return back()->with('flash.error', $e->getMessage());
        }

        return back()->with('flash.success', 'Ditandai Dilamar.');
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now(config('lamaran.timezone'))->startOfDay();
    }
}
