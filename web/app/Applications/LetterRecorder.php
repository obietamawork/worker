<?php

namespace App\Applications;

use App\CoverLetter\LetterFormat;
use App\Models\Application;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Mencatat surat yang diunduh sebagai lamaran berstatus "Disiapkan" (rancangan 5.1).
 *
 * Unduhan ulang untuk perusahaan + posisi yang sama memperbarui lamaran yang masih berjalan.
 * Lamaran yang sudah Ditolak/Diterima tidak ditimpa: unduhan baru membuat lamaran baru.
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
    ): Application {
        $letter = [
            'letter_format' => $format->value,
            'letter_filename' => $filename,
            'letter_text' => $text,
            'letter_saved_at' => CarbonImmutable::now(),
        ];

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
