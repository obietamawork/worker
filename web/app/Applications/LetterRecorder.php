<?php

namespace App\Applications;

use App\CoverLetter\LetterFormat;
use App\Models\Application;
use App\Models\Vacancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Mencatat surat yang diunduh (PDF) atau versi teks yang disalin sebagai lamaran berstatus "Disiapkan"
 * (rancangan 5.5 dan rancangan opsi B 5.5).
 *
 * Unduhan atau salinan ulang untuk perusahaan + posisi yang sama memperbarui lamaran yang masih berjalan.
 * Lamaran yang sudah Ditolak/Diterima tidak ditimpa: unduhan atau salinan baru membuat lamaran baru.
 * Surat PDF dan versi teks disimpan di kolom terpisah, jadi yang satu tidak pernah menimpa yang lain.
 */
final class LetterRecorder
{
    public function record(
        string $company,
        string $position,
        LetterFormat $format,
        string $filename,
        string $text,
        ?string $source,
        CarbonImmutable $today,
        ?Vacancy $vacancy = null,
    ): Application {
        $application = $this->save($company, $position, $source, $today, [
            'letter_format' => $format->value,
            'letter_filename' => $filename,
            'letter_text' => $text,
            'letter_saved_at' => CarbonImmutable::now(),
        ]);

        return $this->link($application, $vacancy);
    }

    public function recordText(
        string $company,
        string $position,
        LetterFormat $format,
        string $text,
        ?string $source,
        CarbonImmutable $today,
        ?Vacancy $vacancy = null,
    ): Application {
        $application = $this->save($company, $position, $source, $today, [
            'plain_letter_format' => $format->value,
            'plain_letter_text' => $text,
            'plain_letter_saved_at' => CarbonImmutable::now(),
        ]);

        return $this->link($application, $vacancy);
    }

    /** Surat dari halaman Lowongan (📄 atau form ✎): tautkan lamaran ke lowongannya. */
    private function link(Application $application, ?Vacancy $vacancy): Application
    {
        if ($vacancy !== null) {
            $application->vacancy_id = $vacancy->id;
            $application->job_url ??= $vacancy->url;
            $application->save();
        }

        return $application;
    }

    /** @param array<string, mixed> $letter Kolom surat yang diisi. */
    private function save(string $company, string $position, ?string $source, CarbonImmutable $today, array $letter): Application
    {
        // 3 percobaan: dua unduhan yang bertabrakan membuat SQLite "database is locked"; percobaan ulang
        // akan menemukan lamaran yang baru dibuat unduhan lain lalu memperbaruinya.
        return DB::transaction(function () use ($company, $position, $source, $today, $letter) {
            $open = array_map(
                fn (ApplicationStatus $status) => $status->value,
                array_filter(ApplicationStatus::cases(), fn (ApplicationStatus $status) => ! $status->isFinal()),
            );

            $existing = Application::query()
                ->where('match_key', Application::matchKey($company, $position))
                ->whereIn('status', $open)
                ->latest('id')
                ->first();

            if ($existing === null) {
                return Application::open(
                    ['company' => $company, 'position' => $position, 'source' => $source, ...$letter],
                    ApplicationStatus::Prepared,
                    $today,
                );
            }

            $existing->fill($letter);
            $existing->source ??= $source;
            $existing->save();

            return $existing;
        }, 3);
    }
}
