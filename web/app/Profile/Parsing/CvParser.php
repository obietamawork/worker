<?php

namespace App\Profile\Parsing;

/**
 * Membaca CV.md atau Resume.md menjadi kepala dokumen, bagian-bagian berisi blok, dan Versi Bisnis.
 *
 * Pola yang dikenali (lihat rancangan unduh CV, bagian 5.1):
 * - "# CV - Nama" di baris pertama, lalu satu baris judul tebal dan 1-2 baris kontak.
 * - "## Bagian", "### Judul | tanggal" (entri), "**Teks** | tanggal" (entri, baris biasa tepat
 *   di bawahnya menjadi subjudul), "- butir", dan paragraf.
 * - "## Versi Bisnis" di akhir file berisi "### Judul", "### Profil", dan "### Urutan bagian" (opsional).
 *
 * Teks di paragraf dan butir disimpan apa adanya, termasuk **tebal**; pengamanan HTML dilakukan saat dirender.
 */
final class CvParser
{
    private const BUSINESS = 'Versi Bisnis';

    private const BUSINESS_PARTS = ['Judul', 'Profil', 'Urutan bagian'];

    private string $file = '';

    /** @var list<string> */
    private array $problems = [];

    /**
     * @return array{
     *     name: string,
     *     title: string,
     *     contacts: list<list<string>>,
     *     sections: list<array{title: string, blocks: list<array>}>,
     *     business: array{title: string, profile: list<array>, order: ?list<string>},
     * }
     *
     * @throws ProfileParseException
     */
    public function parse(string $markdown, string $file): array
    {
        $this->file = $file;
        $this->problems = [];

        /** @var list<array{no: int, raw: string}> $lines */
        $lines = [];
        foreach (explode("\n", MarkdownText::normalize($markdown)) as $i => $raw) {
            $lines[] = ['no' => $i + 1, 'raw' => rtrim($raw)];
        }

        $name = $this->name($lines[0]['raw'] ?? '');

        $firstSection = null;
        foreach ($lines as $i => $line) {
            if (str_starts_with($line['raw'], '## ')) {
                $firstSection = $i;
                break;
            }
        }

        [$title, $contacts] = $this->header(array_slice($lines, 1, $firstSection === null ? null : $firstSection - 1));

        $sections = [];
        $business = null;

        if ($firstSection === null) {
            $this->problem(null, 'tidak ada bagian (## Nama bagian)');
        } else {
            [$sections, $business] = $this->sections(array_slice($lines, $firstSection));
        }

        if ($business === null && $firstSection !== null) {
            $this->problem(null, 'bagian "## '.self::BUSINESS.'" tidak ditemukan');
        }

        if ($this->problems !== []) {
            throw new ProfileParseException($this->problems);
        }

        return [
            'name' => $name,
            'title' => $title,
            'contacts' => $contacts,
            'sections' => $sections,
            'business' => $business,
        ];
    }

    private function name(string $firstLine): string
    {
        if (preg_match('/^# (.+?) - (.+)$/u', $firstLine, $m) && trim($m[2]) !== '') {
            return trim($m[2]);
        }

        $this->problem(1, 'baris pertama harus berupa judul dokumen dengan nama, misalnya "# CV - Nama Lengkap"');

        return '';
    }

    /**
     * Baris judul tebal pertama, lalu baris kontak di bawahnya.
     *
     * @param  list<array{no: int, raw: string}>  $lines
     * @return array{0: string, 1: list<list<string>>}
     */
    private function header(array $lines): array
    {
        $title = null;
        $contacts = [];

        foreach ($lines as $line) {
            $text = trim($line['raw']);

            if ($text === '') {
                continue;
            }

            if ($title === null) {
                if (preg_match('/^\*\*(.+)\*\*$/u', $text, $m)) {
                    $title = trim($m[1]);
                }

                continue;
            }

            $contacts[] = array_values(array_filter(
                array_map('trim', explode(' | ', $text)),
                fn (string $item) => $item !== '',
            ));
        }

        if ($title === null) {
            $this->problem(null, 'baris judul tebal (**...**) di bawah nama tidak ditemukan');
        }

        return [$title ?? '', $contacts];
    }

    /**
     * @param  list<array{no: int, raw: string}>  $lines  Dimulai dari "## " pertama.
     * @return array{0: list<array{title: string, blocks: list<array>}>, 1: ?array}
     */
    private function sections(array $lines): array
    {
        /** @var list<array{title: string, no: int, lines: list<array{no: int, raw: string}>}> $groups */
        $groups = [];

        foreach ($lines as $line) {
            if (str_starts_with($line['raw'], '## ')) {
                $groups[] = ['title' => trim(substr($line['raw'], 3)), 'no' => $line['no'], 'lines' => []];
            } else {
                $groups[count($groups) - 1]['lines'][] = $line;
            }
        }

        $sections = [];
        $seen = [];
        $businessGroup = null;

        foreach ($groups as $group) {
            if ($businessGroup !== null) {
                $this->problem($group['no'], '"## '.self::BUSINESS.'" harus menjadi bagian terakhir, tetapi ada "## '.$group['title'].'" sesudahnya');

                continue;
            }

            if ($group['title'] === self::BUSINESS) {
                $businessGroup = $group;

                continue;
            }

            if (isset($seen[$group['title']])) {
                $this->problem($group['no'], 'bagian "'.$group['title'].'" muncul dua kali');
            }

            $seen[$group['title']] = true;
            $sections[] = ['title' => $group['title'], 'blocks' => $this->blocks($group['lines'])];
        }

        $business = $businessGroup === null
            ? null
            : $this->business($businessGroup, array_column($sections, 'title'));

        return [$sections, $business];
    }

    /**
     * @param  list<array{no: int, raw: string}>  $lines
     * @return list<array>
     */
    private function blocks(array $lines): array
    {
        $blocks = [];
        $paragraph = [];
        $bullets = [];
        $awaitingSubtitle = false;

        $flush = function () use (&$blocks, &$paragraph, &$bullets): void {
            if ($paragraph !== []) {
                $blocks[] = ['type' => 'paragraph', 'lines' => $paragraph];
                $paragraph = [];
            }

            if ($bullets !== []) {
                $blocks[] = ['type' => 'bullets', 'items' => $bullets];
                $bullets = [];
            }
        };

        foreach ($lines as $line) {
            $raw = $line['raw'];
            $text = trim($raw);

            if ($text === '') {
                $flush();
                $awaitingSubtitle = false;

                continue;
            }

            if (str_starts_with($text, '### ')) {
                $flush();
                $blocks[] = $this->entry(trim(substr($text, 4)));
                $awaitingSubtitle = false;

                continue;
            }

            if (str_starts_with($text, '- ')) {
                if ($paragraph !== []) {
                    $blocks[] = ['type' => 'paragraph', 'lines' => $paragraph];
                    $paragraph = [];
                }
                $bullets[] = trim(substr($text, 2));
                $awaitingSubtitle = false;

                continue;
            }

            if ($bullets !== [] && $raw !== $text && $raw[0] === ' ') {
                $bullets[count($bullets) - 1] .= ' '.$text;

                continue;
            }

            if ($paragraph === [] && preg_match('/^\*\*(.+?)\*\*\s+\|\s+(.+)$/u', $text, $m)) {
                $flush();
                $blocks[] = ['type' => 'entry', 'title' => trim($m[1]), 'date' => trim($m[2]), 'subtitle' => null];
                $awaitingSubtitle = true;

                continue;
            }

            if ($awaitingSubtitle) {
                $blocks[count($blocks) - 1]['subtitle'] = $text;
                $awaitingSubtitle = false;

                continue;
            }

            if ($bullets !== []) {
                $blocks[] = ['type' => 'bullets', 'items' => $bullets];
                $bullets = [];
            }

            $paragraph[] = $text;
        }

        $flush();

        return $blocks;
    }

    /** "Judul | tanggal" dipisah pada " | " terakhir. */
    private function entry(string $heading): array
    {
        $pos = strrpos($heading, ' | ');

        return $pos === false
            ? ['type' => 'entry', 'title' => $heading, 'date' => null, 'subtitle' => null]
            : ['type' => 'entry', 'title' => trim(substr($heading, 0, $pos)), 'date' => trim(substr($heading, $pos + 3)), 'subtitle' => null];
    }

    /**
     * @param  array{title: string, no: int, lines: list<array{no: int, raw: string}>}  $group
     * @param  list<string>  $sectionTitles
     * @return array{title: string, profile: list<array>, order: ?list<string>}
     */
    private function business(array $group, array $sectionTitles): array
    {
        /** @var array<string, array{no: int, lines: list<array{no: int, raw: string}>}> $parts */
        $parts = [];
        $current = null;

        foreach ($group['lines'] as $line) {
            $text = trim($line['raw']);

            if (str_starts_with($text, '### ')) {
                $name = trim(substr($text, 4));

                if (! in_array($name, self::BUSINESS_PARTS, true)) {
                    $this->problem($line['no'], '"### '.$name.'" tidak dikenal di '.self::BUSINESS.'; yang dikenal hanya "### Judul", "### Profil", dan "### Urutan bagian"');
                    $current = null;

                    continue;
                }

                $parts[$name] = ['no' => $line['no'], 'lines' => []];
                $current = $name;

                continue;
            }

            if ($current !== null) {
                $parts[$current]['lines'][] = $line;
            }
        }

        $title = '';
        foreach ($parts['Judul']['lines'] ?? [] as $line) {
            $text = trim($line['raw']);
            if ($text !== '') {
                $title = preg_match('/^\*\*(.+)\*\*$/u', $text, $m) ? trim($m[1]) : $text;
                break;
            }
        }

        if ($title === '') {
            $this->problem($parts['Judul']['no'] ?? $group['no'], '"### Judul" di '.self::BUSINESS.' kosong atau tidak ada');
        }

        $profile = $this->blocks($parts['Profil']['lines'] ?? []);
        if ($profile === []) {
            $this->problem($parts['Profil']['no'] ?? $group['no'], '"### Profil" di '.self::BUSINESS.' kosong atau tidak ada');
        }

        $order = isset($parts['Urutan bagian'])
            ? $this->order($parts['Urutan bagian'], $sectionTitles)
            : null;

        return ['title' => $title, 'profile' => $profile, 'order' => $order];
    }

    /**
     * @param  array{no: int, lines: list<array{no: int, raw: string}>}  $part
     * @param  list<string>  $sectionTitles
     * @return list<string>
     */
    private function order(array $part, array $sectionTitles): array
    {
        $order = [];

        foreach ($part['lines'] as $line) {
            $text = trim($line['raw']);

            if ($text === '') {
                continue;
            }

            if (! str_starts_with($text, '- ')) {
                $this->problem($line['no'], 'Urutan bagian hanya boleh berisi butir "- Nama bagian"');

                continue;
            }

            $name = trim(substr($text, 2));

            if (! in_array($name, $sectionTitles, true)) {
                $this->problem($line['no'], 'Urutan bagian tidak cocok: tidak ada bagian "'.$name.'" di dokumen');
            } elseif (in_array($name, $order, true)) {
                $this->problem($line['no'], 'Urutan bagian tidak cocok: bagian "'.$name.'" disebut dua kali');
            } else {
                $order[] = $name;
            }
        }

        foreach ($sectionTitles as $title) {
            if (! in_array($title, $order, true)) {
                $this->problem($part['no'], 'Urutan bagian tidak cocok: bagian "'.$title.'" belum disebut');
            }
        }

        return $order;
    }

    private function problem(?int $line, string $message): void
    {
        $this->problems[] = $this->file.($line === null ? ': ' : " baris {$line}: ").$message;
    }
}
