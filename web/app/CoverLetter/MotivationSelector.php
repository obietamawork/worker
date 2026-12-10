<?php

namespace App\CoverLetter;

/**
 * Memilih kalimat motivasi M1-M7 dari kata kunci, tanpa AI. Polanya sama dengan RoleParagraphSelector:
 * judul posisi diperiksa lebih dulu, judul developer tidak melihat teks iklan, lalu teks iklan, lalu M1.
 * R&D (M7) hanya dikenali dari judul posisi, tidak dari teks iklan.
 *
 * Kalimat motivasi dipilih terpisah dari paragraf peran, karena R4 dipakai untuk BD, Sales, dan MT,
 * sedangkan R2 dipakai untuk AI dan R&D.
 */
final class MotivationSelector
{
    /**
     * Urutan penting: frasa yang lebih spesifik diperiksa lebih dulu.
     * Misalnya "Sales Engineer" ke M3 sebelum "sales" ke M5. M7 tidak ada di sini: lihat select().
     *
     * @var list<array{MotivationCode, string}>
     */
    private const RULES = [
        [MotivationCode::M3, '/\b(sales engineer|pre-?sales|solutions? engineer|implementation|technical consultant)\b/i'],
        [MotivationCode::M4, '/\bbusiness development\b/i'],
        [MotivationCode::M6, '/\bmanagement trainee\b/i'],
        [MotivationCode::M6, '/\bMT\b/'],
        [MotivationCode::M5, '/\b(sales|account executive)\b/i'],
        [MotivationCode::M2, '/\b(AI|LLM|machine learning|generative AI|chatbot|NLP)\b/i'],
    ];

    public function select(string $position, ?string $adText): MotivationCode
    {
        // R&D diperiksa lebih dulu dan hanya pada judul ("AI Research Engineer" ke M7), tidak pada teks iklan.
        if (preg_match(RoleParagraphSelector::RND_TITLE, $position)) {
            return MotivationCode::M7;
        }

        $fromTitle = $this->match($position);
        if ($fromTitle !== null) {
            return $fromTitle;
        }

        if (preg_match(RoleParagraphSelector::DEVELOPER_TITLE, $position)) {
            return MotivationCode::M1;
        }

        return ($adText === null ? null : $this->match($adText)) ?? MotivationCode::M1;
    }

    private function match(string $text): ?MotivationCode
    {
        foreach (self::RULES as [$code, $pattern]) {
            if (preg_match($pattern, $text)) {
                return $code;
            }
        }

        return null;
    }
}
