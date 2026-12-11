<?php

namespace App\Vacancies;

use App\CoverLetter\CoverLetterBuilder;
use App\CoverLetter\CoverLetterDraft;
use App\CoverLetter\CoverLetterInput;
use App\CoverLetter\CoverLetterPdf;
use App\CoverLetter\LetterFormat;
use App\Models\Vacancy;
use App\Profile\Profile;
use Carbon\CarbonImmutable;

/**
 * Surat sekali klik dari baris lowongan (rancangan Plan 4 5.8): langsung diunduh hanya kalau tidak ada
 * peringatan sama sekali; selain itu form Buat Cover Letter dibuka dengan isian dari lowongan.
 * Lowongan dengan kalimat perusahaan dari AI (Plan 5) selalu membuka form, supaya kalimat AI dilihat pemilik dulu.
 */
final class QuickLetter
{
    private const ENGLISH = '/\b(?:requirements|qualifications|responsibilities|experience|you will|we are)\b/iu';

    private const INDONESIAN = '/\b(?:persyaratan|kualifikasi|tanggung jawab|pengalaman|kami|anda)\b/iu';

    public const AI_SENTENCE_REASON = 'Kalimat perusahaan dari AI sudah diisi. Periksa dulu, lalu unduh.';

    public function __construct(
        private CoverLetterBuilder $builder,
        private CoverLetterPdf $pdf,
    ) {}

    public static function isEnglish(?string $text): bool
    {
        if ($text === null || trim($text) === '') {
            return false;
        }

        $english = preg_match_all(self::ENGLISH, $text);
        $indonesian = preg_match_all(self::INDONESIAN, $text);

        return $english > $indonesian && $english >= 2;
    }

    /** Kalimat perusahaan dari analisis AI yang berhasil, dalam bahasa format surat; null kalau tidak ada. */
    public static function companySentence(Vacancy $v, LetterFormat $format): ?string
    {
        $analysis = $v->analysis;
        if ($analysis === null || $analysis->status !== 'ok' || ! is_array($analysis->result)) {
            return null;
        }

        $sentence = $analysis->result[$format === LetterFormat::English ? 'sentence_en' : 'sentence_id'] ?? null;

        return is_string($sentence) && trim($sentence) !== '' ? trim($sentence) : null;
    }

    public function input(Vacancy $v, Profile $profile): ?CoverLetterInput
    {
        $company = trim((string) $v->company);
        $position = trim((string) $v->position);
        if ($company === '' || $position === '') {
            return null;
        }

        $format = self::isEnglish($v->ad_text) ? LetterFormat::English : LetterFormat::Indonesian;
        $domain = strtolower((string) $v->domain);

        return new CoverLetterInput(
            company: $company,
            position: $position,
            format: $format,
            source: str_starts_with($domain, 'www.') ? substr($domain, 4) : ($domain !== '' ? $domain : null),
            attachments: $format === LetterFormat::Indonesian && in_array('CV', $profile->availableAttachments(), true) ? ['CV'] : [],
            adText: $v->ad_text,
        );
    }

    /** @return array{download: bool, reason: ?string, draft: ?CoverLetterDraft, pdf: ?array{bytes: string, pages: int, warnings: list<string>}} */
    public function attempt(Vacancy $v, Profile $profile, CarbonImmutable $today): array
    {
        $input = $this->input($v, $profile);
        if ($input === null) {
            return ['download' => false, 'reason' => 'Perusahaan atau posisi belum terbaca.', 'draft' => null, 'pdf' => null];
        }
        if (self::companySentence($v, $input->format) !== null) {
            return ['download' => false, 'reason' => self::AI_SENTENCE_REASON, 'draft' => null, 'pdf' => null];
        }

        $draft = $this->builder->build($input, $profile, $today);
        $pdf = $this->pdf->check($draft->text);
        $warnings = [...$draft->warnings, ...$pdf['warnings']];

        if ($warnings !== []) {
            return ['download' => false, 'reason' => 'Surat punya peringatan: '.implode('; ', $warnings), 'draft' => $draft, 'pdf' => $pdf];
        }

        return ['download' => true, 'reason' => null, 'draft' => $draft, 'pdf' => $pdf];
    }
}
