<?php

namespace App\CoverLetter;

/**
 * Memilih paragraf peran R1-R4 dari kata kunci, tanpa AI.
 *
 * Judul posisi diperiksa lebih dulu. Teks iklan baru dipakai kalau judul tidak cocok dengan
 * aturan mana pun, karena iklan developer sering menyebut "sales" atau "AI" secara sambil lalu.
 * Lowongan R&D memakai R2 selama belum ada paragraf R&D sendiri.
 */
final class RoleParagraphSelector
{
    /**
     * Urutan penting: frasa yang lebih spesifik diperiksa lebih dulu.
     *
     * @var list<array{RoleCode, string}>
     */
    private const RULES = [
        [RoleCode::R3, '/\b(business development engineer|sales engineer|pre-?sales)\b/i'],
        [RoleCode::R4, '/\b(business development|sales|account executive|management trainee)\b/i'],
        [RoleCode::R4, '/\bMT\b/'],
        [RoleCode::R3, '/\b(solutions? engineer|implementation|technical consultant)\b/i'],
        [RoleCode::R2, '/\b(AI|LLM|machine learning|generative AI|chatbot|NLP)\b/i'],
    ];

    /**
     * Lowongan R&D: hanya dicek pada judul posisi, juga dipakai MotivationSelector.
     * Kata "riset" di teks iklan (misalnya "riset pasar") tidak menjadikan lowongan itu lowongan R&D.
     */
    public const RND_TITLE = '/(\bR&D\b|\bresearch\b|\briset\b|\bpenelitian\b)/i';

    /** Judul posisi developer: dipakai tanpa melihat teks iklan. Hanya untuk judul posisi, juga dipakai MotivationSelector. */
    public const DEVELOPER_TITLE = '/\b(developer|programmer|software engineer|back-?end|front-?end|full ?stack|web)\b/i';

    public function select(string $position, ?string $adText): RoleCode
    {
        $fromTitle = $this->match($position);
        if ($fromTitle !== null) {
            return $fromTitle;
        }

        if (preg_match(self::RND_TITLE, $position)) {
            return RoleCode::R2;
        }

        if (preg_match(self::DEVELOPER_TITLE, $position)) {
            return RoleCode::R1;
        }

        return ($adText === null ? null : $this->match($adText)) ?? RoleCode::R1;
    }

    public function isManagementTrainee(string $position, ?string $adText): bool
    {
        $text = $position."\n".($adText ?? '');

        return preg_match('/\bmanagement trainee\b/i', $text) === 1
            || preg_match('/\bMT\b/', $text) === 1;
    }

    private function match(string $text): ?RoleCode
    {
        foreach (self::RULES as [$role, $pattern]) {
            if (preg_match($pattern, $text)) {
                return $role;
            }
        }

        return null;
    }
}
