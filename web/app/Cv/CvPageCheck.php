<?php

namespace App\Cv;

use App\Models\ProfileSnapshot;
use App\Profile\Profile;
use Throwable;

/**
 * Menghitung jumlah halaman kedelapan kombinasi CV/Resume × ID/EN × Teknologi/Bisnis setelah impor,
 * menyimpannya di snapshot, dan memberi peringatan untuk yang lebih dari dua halaman.
 */
final class CvPageCheck
{
    public const MAX_PAGES = 2;

    public function __construct(private readonly CvPdf $pdf) {}

    public static function key(CvKind $kind, CvLanguage $language, CvVariant $variant): string
    {
        return "{$kind->value}.{$language->value}.{$variant->value}";
    }

    /** @return array<string, int> Kunci seperti "cv.id.teknologi". */
    public function measure(Profile $profile): array
    {
        $pages = [];

        foreach (self::combinations() as [$kind, $language, $variant]) {
            $pages[self::key($kind, $language, $variant)] = $this->pdf->render($profile, $kind, $language, $variant)['pages'];
        }

        return $pages;
    }

    /**
     * Menghitung untuk snapshot terbaru dan menyimpan hasilnya.
     * Kegagalan menghitung hanya menjadi peringatan: impornya sendiri sudah berhasil.
     *
     * @return list<string> Peringatan, misalnya "CV EN versi Bisnis: 3 halaman".
     */
    public function recordLatest(): array
    {
        $snapshot = ProfileSnapshot::query()->latest('id')->first();

        if ($snapshot === null) {
            return [];
        }

        $profile = Profile::fromArray($snapshot->data);

        if (! $profile->hasCv()) {
            return [];
        }

        try {
            $pages = $this->measure($profile);
        } catch (Throwable $e) {
            report($e);

            return ['Jumlah halaman CV dan Resume tidak bisa dihitung.'];
        }

        $snapshot->update(['cv_pages' => $pages]);

        $warnings = [];
        foreach (self::combinations() as [$kind, $language, $variant]) {
            $count = $pages[self::key($kind, $language, $variant)];

            if ($count > self::MAX_PAGES) {
                $warnings[] = "{$kind->label()} {$language->label()} versi {$variant->label()}: {$count} halaman";
            }
        }

        return $warnings;
    }

    /** @return list<array{0: CvKind, 1: CvLanguage, 2: CvVariant}> */
    private static function combinations(): array
    {
        $all = [];

        foreach (CvKind::cases() as $kind) {
            foreach (CvLanguage::cases() as $language) {
                foreach (CvVariant::cases() as $variant) {
                    $all[] = [$kind, $language, $variant];
                }
            }
        }

        return $all;
    }
}
