<?php

namespace App\Profile\Parsing;

use App\CoverLetter\MotivationCode;

/**
 * Membaca template surat, template versi teks, paragraf peran, dan kalimat motivasi dari CoverLetter.md.
 */
final class CoverLetterParser
{
    private const FILE = 'CoverLetter.md';

    private const ROLES = ['R1', 'R2', 'R3', 'R4'];

    /**
     * @return array{
     *     format_a: string,
     *     format_b: string,
     *     no_source_sentence: string,
     *     paragraphs: array<string, array{id: string, en: string}>,
     *     mt_sentence: array{id: string, en: string},
     *     text_a: string,
     *     text_b: string,
     *     motivations: array<string, array{id: string, en: string}>,
     * }
     */
    public function parse(string $markdown): array
    {
        $markdown = MarkdownText::normalize($markdown);
        $problems = [];

        $formatA = $this->template($markdown, 'Format A', $problems);
        $formatB = $this->template($markdown, 'Format B', $problems);

        $noSource = null;
        if (preg_match('/^Kalau `\{sumber_lowongan\}` kosong, kalimat pertama menjadi:\s*"(.+)"\s*$/mu', $markdown, $m)) {
            $noSource = trim($m[1]);
        } else {
            $problems[] = self::FILE.': kalimat pengganti saat sumber lowongan kosong ("Kalau `{sumber_lowongan}` kosong, ...") tidak ditemukan';
        }

        $paragraphs = [];
        foreach (self::ROLES as $role) {
            $section = MarkdownText::section($markdown, preg_quote($role, '/').'\.', 3);

            if ($section === null) {
                $problems[] = self::FILE.": paragraf peran {$role} (judul \"### {$role}.\") tidak ditemukan";

                continue;
            }

            foreach (['id' => '**ID:**', 'en' => '**EN:**'] as $lang => $marker) {
                $text = MarkdownText::codeBlockAfter($section, $marker);

                if ($text === null || trim($text) === '') {
                    $problems[] = self::FILE.": paragraf peran {$role} bagian {$marker} (blok kode) tidak ditemukan";
                } else {
                    $paragraphs[$role][$lang] = trim($text);
                }
            }
        }

        $mt = $this->mtSentence($markdown, $problems);

        $textA = $this->template($markdown, 'Versi teks A', $problems);
        $textB = $this->template($markdown, 'Versi teks B', $problems);
        $motivations = $this->motivations($markdown, $problems);

        if ($problems !== []) {
            throw new ProfileParseException($problems);
        }

        return [
            'format_a' => $formatA,
            'format_b' => $formatB,
            'no_source_sentence' => $noSource,
            'paragraphs' => $paragraphs,
            'mt_sentence' => $mt,
            'text_a' => $textA,
            'text_b' => $textB,
            'motivations' => $motivations,
        ];
    }

    /**
     * Kalimat motivasi M1-M7. Harus teks biasa: penyusun surat mengisi semua isian dalam satu langkah,
     * jadi isian di dalam kalimat motivasi akan tercetak apa adanya.
     *
     * @param  list<string>  $problems
     * @return array<string, array{id: string, en: string}>
     */
    private function motivations(string $markdown, array &$problems): array
    {
        $motivations = [];

        foreach (MotivationCode::cases() as $code) {
            $name = $code->value;
            $section = MarkdownText::section($markdown, preg_quote($name, '/').'\.', 3);

            if ($section === null) {
                $problems[] = self::FILE.": kalimat motivasi {$name} (judul \"### {$name}.\") tidak ditemukan";

                continue;
            }

            foreach (['id' => '**ID:**', 'en' => '**EN:**'] as $lang => $marker) {
                $text = MarkdownText::codeBlockAfter($section, $marker);

                if ($text === null || trim($text) === '') {
                    $problems[] = self::FILE.": kalimat motivasi {$name} bagian {$marker} (blok kode) tidak ditemukan";
                } elseif (preg_match('/\{[^}]*\}/', $text, $placeholder)) {
                    $problems[] = self::FILE.": kalimat motivasi {$name} bagian {$marker} berisi isian {$placeholder[0]}; kalimat motivasi harus teks biasa";
                } else {
                    $motivations[$name][$lang] = trim($text);
                }
            }
        }

        return $motivations;
    }

    /** @param list<string> $problems */
    private function template(string $markdown, string $name, array &$problems): ?string
    {
        $section = MarkdownText::section($markdown, preg_quote($name, '/'), 2);
        $block = $section === null ? null : MarkdownText::firstCodeBlock($section);

        if ($block === null || trim($block) === '') {
            $problems[] = self::FILE.": template \"{$name}\" (judul \"## {$name}\" diikuti blok kode) tidak ditemukan";

            return null;
        }

        return trim($block, "\n");
    }

    /**
     * @param  list<string>  $problems
     * @return array{id: string, en: string}|null
     */
    private function mtSentence(string $markdown, array &$problems): ?array
    {
        $pos = strpos($markdown, 'Kalimat tambahan untuk Management Trainee');
        $after = $pos === false ? '' : substr($markdown, $pos);
        $result = [];

        foreach (['id' => 'ID', 'en' => 'EN'] as $lang => $label) {
            if (preg_match('/^- \*\*'.$label.':\*\* `([^`]+)`/mu', $after, $m)) {
                $result[$lang] = trim($m[1]);
            } else {
                $problems[] = self::FILE.": kalimat tambahan Management Trainee bagian {$label} tidak ditemukan";
            }
        }

        return count($result) === 2 ? $result : null;
    }
}
