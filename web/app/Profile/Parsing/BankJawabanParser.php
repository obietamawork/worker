<?php

namespace App\Profile\Parsing;

/**
 * Membaca BankJawaban.md menjadi kategori → entri → isian.
 *
 * Format (lihat rencana 2):
 * - "## Judul" membuka kategori, "### Judul" membuka entri di dalamnya.
 * - Tabel "| Isian | ID | EN |" berisi isian pendek, satu per baris.
 * - "#### Label (ID) [maks 300]" membuka teks panjang; pasangan (ID)/(EN) digabung.
 * - Baris "> ..." adalah catatan dan diabaikan. Teks sebelum "##" pertama diabaikan.
 * - Nilai "[ISI SENDIRI: petunjuk]" atau nilai kosong berarti belum diisi.
 */
final class BankJawabanParser
{
    private const FILE = 'BankJawaban.md';

    private const PENDING = '/^\[\s*ISI SENDIRI\s*:?\s*(.*?)\s*\]$/isu';

    /** @var list<array{name: string, groups: list<array{name: ?string, items: list<array>}>}> */
    private array $categories = [];

    /** @var list<array{0: ?int, 1: string}> */
    private array $problems = [];

    /** Mode tabel yang sedang dibaca: null, 'separator', 'body', atau 'skip'. */
    private ?string $table = null;

    /** @var array{label: string, lang: string, limit: ?int, line: int, lines: list<string>}|null */
    private ?array $long = null;

    /** @var array<string, array{index: int, long: bool, langs: list<string>}> Label yang sudah ada di entri aktif. */
    private array $seen = [];

    /**
     * @return list<array{
     *     name: string,
     *     groups: list<array{
     *         name: ?string,
     *         items: list<array{label: string, id: ?string, en: ?string, long: bool, limit: ?int, pending: bool}>,
     *     }>,
     * }>
     *
     * @throws ProfileParseException
     */
    public function parse(string $markdown): array
    {
        $this->categories = [];
        $this->problems = [];
        $this->table = null;
        $this->long = null;
        $this->seen = [];

        $started = false;

        foreach (explode("\n", MarkdownText::normalize($markdown)) as $index => $raw) {
            $no = $index + 1;
            $line = rtrim($raw);
            $text = trim($line);

            if (! $started) {
                if (! preg_match('/^##\s+\S/u', $text) || str_starts_with($text, '###')) {
                    continue;
                }
                $started = true;
            }

            $isHeading = (bool) preg_match('/^(#{1,6})\s+(.*?)\s*$/u', $text, $heading);

            if ($this->long !== null) {
                if (! $isHeading && ! str_starts_with($text, '|')) {
                    if (! str_starts_with($text, '>')) {
                        $this->long['lines'][] = $line;
                    }

                    continue;
                }

                $this->flushLong();
            }

            if (str_starts_with($text, '|')) {
                $this->tableLine($text, $no);

                continue;
            }

            $this->table = null;

            if ($text === '' || str_starts_with($text, '>')) {
                continue;
            }

            if ($isHeading) {
                $this->heading(strlen($heading[1]), $heading[2], $no);

                continue;
            }

            $this->problem($no, 'teks di luar tabel atau teks panjang: "'.$this->excerpt($text).'"');
        }

        if ($this->long !== null) {
            $this->flushLong();
        }

        if ($this->categories === []) {
            $this->problem(null, 'tidak ada kategori (judul "## ...")');
        }

        if ($this->problems !== []) {
            usort($this->problems, fn (array $a, array $b) => ($a[0] ?? PHP_INT_MAX) <=> ($b[0] ?? PHP_INT_MAX));

            throw new ProfileParseException(array_map(
                fn (array $p) => self::FILE.($p[0] === null ? ': ' : " baris {$p[0]}: ").$p[1],
                $this->problems,
            ));
        }

        return array_map(fn (array $category) => [
            'name' => $category['name'],
            'groups' => array_map(fn (array $group) => [
                'name' => $group['name'],
                'items' => array_map($this->finalize(...), $group['items']),
            ], $category['groups']),
        ], $this->categories);
    }

    private function heading(int $level, string $title, int $no): void
    {
        $this->table = null;

        if ($title === '') {
            $this->problem($no, 'judul kosong');

            return;
        }

        match ($level) {
            2 => $this->openCategory($title),
            3 => $this->openGroup($title),
            4 => $this->openLong($title, $no),
            default => $this->problem($no, 'teks di luar tabel atau teks panjang: "'.$this->excerpt(str_repeat('#', $level).' '.$title).'"'),
        };
    }

    private function openCategory(string $name): void
    {
        $this->categories[] = ['name' => $name, 'groups' => []];
        $this->seen = [];
    }

    private function openGroup(?string $name): void
    {
        $this->categories[array_key_last($this->categories)]['groups'][] = ['name' => $name, 'items' => []];
        $this->seen = [];
    }

    private function openLong(string $title, int $no): void
    {
        $limit = null;
        if (preg_match('/\s*\[maks\s+(\d+)\]/iu', $title, $m)) {
            $limit = (int) $m[1];
            $title = str_replace($m[0], '', $title);
        }

        $lang = 'id';
        if (preg_match('/\s*\((ID|EN)\)\s*$/iu', $title, $m)) {
            $lang = strtolower($m[1]);
            $title = substr($title, 0, -strlen($m[0]));
        }

        $label = trim($title);

        if ($label === '') {
            $this->problem($no, 'isian tanpa nama');

            return;
        }

        $this->long = ['label' => $label, 'lang' => $lang, 'limit' => $limit, 'line' => $no, 'lines' => []];
    }

    private function flushLong(): void
    {
        $long = $this->long;
        $this->long = null;

        $text = str_replace('**', '', implode("\n", array_map('rtrim', $long['lines'])));
        $text = trim((string) preg_replace('/\n{3,}/', "\n\n", $text));
        $value = $text === '' ? null : $text;
        $this->checkPlaceholders([$value], $long['line']);

        $seen = $this->seen[$long['label']] ?? null;

        if ($seen !== null) {
            if (! $seen['long'] || in_array($long['lang'], $seen['langs'], true)) {
                $this->duplicate($long['label'], $long['line']);

                return;
            }

            $items = &$this->currentItems();
            $items[$seen['index']][$long['lang']] = $value;
            $items[$seen['index']]['limit'] ??= $long['limit'];
            $this->seen[$long['label']]['langs'][] = $long['lang'];

            return;
        }

        $this->addItem($long['label'], $long['lang'] === 'id' ? $value : null, $long['lang'] === 'en' ? $value : null, true, $long['limit']);
        $this->seen[$long['label']]['langs'] = [$long['lang']];
    }

    private function tableLine(string $text, int $no): void
    {
        if ($this->table === 'skip') {
            return;
        }

        $cells = $this->cells($text);

        if ($this->table === null) {
            if (array_map('mb_strtolower', $cells) !== ['isian', 'id', 'en']) {
                $this->problem($no, 'judul kolom tabel harus "Isian | ID | EN"');
                $this->table = 'skip';

                return;
            }

            $this->table = 'separator';

            return;
        }

        if ($this->table === 'separator') {
            $this->table = 'body';

            if (array_filter($cells, fn (string $c) => ! preg_match('/^:?-{3,}:?$/', $c)) === []) {
                return;
            }

            $this->problem($no, 'garis pemisah tabel "|---|---|---|" tidak ditemukan');
        }

        if (count($cells) !== 3) {
            $this->problem($no, 'baris tabel harus 3 kolom');

            return;
        }

        [$label, $id, $en] = $cells;

        if ($label === '') {
            $this->problem($no, 'isian tanpa nama');

            return;
        }

        if (isset($this->seen[$label])) {
            $this->duplicate($label, $no);

            return;
        }

        $this->checkPlaceholders([$id, $en], $no);
        $this->addItem($label, $id === '' ? null : $id, $en === '' ? null : $en, false, null);
    }

    /**
     * Penanda ISI SENDIRI hanya sah sebagai seluruh isi. Kalau terselip di dalam kalimat,
     * isian itu akan tampil siap salin dan penandanya ikut tertempel di form.
     *
     * @param  list<?string>  $values
     */
    private function checkPlaceholders(array $values, int $no): void
    {
        foreach ($values as $value) {
            if ($value !== null && preg_match('/ISI\s+SENDIRI/iu', $value) && ! preg_match(self::PENDING, $value)) {
                $this->problem($no, 'penanda ISI SENDIRI harus menjadi seluruh isi, misalnya "[ISI SENDIRI: petunjuk]"');

                return;
            }
        }
    }

    private function addItem(string $label, ?string $id, ?string $en, bool $long, ?int $limit): void
    {
        $groups = &$this->categories[array_key_last($this->categories)]['groups'];

        if ($groups === []) {
            $groups[] = ['name' => null, 'items' => []];
        }

        $items = &$groups[array_key_last($groups)]['items'];
        $items[] = ['label' => $label, 'id' => $id, 'en' => $en, 'long' => $long, 'limit' => $limit];
        $this->seen[$label] = ['index' => array_key_last($items), 'long' => $long, 'langs' => []];
    }

    /** @return array<int, array> */
    private function &currentItems(): array
    {
        $groups = &$this->categories[array_key_last($this->categories)]['groups'];

        return $groups[array_key_last($groups)]['items'];
    }

    /**
     * @param  array{label: string, id: ?string, en: ?string, long: bool, limit: ?int}  $item
     * @return array{label: string, id: ?string, en: ?string, long: bool, limit: ?int, pending: bool}
     */
    private function finalize(array $item): array
    {
        foreach ([$item['id'], $item['en']] as $value) {
            if ($value !== null && preg_match(self::PENDING, $value, $m)) {
                return [
                    'label' => $item['label'],
                    'id' => $m[1] === '' ? null : $m[1],
                    'en' => null,
                    'long' => $item['long'],
                    'limit' => $item['limit'],
                    'pending' => true,
                ];
            }
        }

        return [
            'label' => $item['label'],
            'id' => $item['id'],
            'en' => $item['en'],
            'long' => $item['long'],
            'limit' => $item['limit'],
            'pending' => $item['id'] === null && $item['en'] === null,
        ];
    }

    /** @return list<string> */
    private function cells(string $text): array
    {
        $inner = substr($text, 1);
        if (str_ends_with($inner, '|')) {
            $inner = substr($inner, 0, -1);
        }

        return array_map('trim', explode('|', $inner));
    }

    private function duplicate(string $label, int $no): void
    {
        $category = $this->categories[array_key_last($this->categories)];
        $group = $category['groups'] === [] ? null : $category['groups'][array_key_last($category['groups'])]['name'];
        $where = $group === null ? $category['name'] : "{$category['name']} › {$group}";

        $this->problem($no, "isian \"{$label}\" muncul dua kali di \"{$where}\"");
    }

    private function excerpt(string $text): string
    {
        return mb_strlen($text) > 40 ? mb_substr($text, 0, 40).'…' : $text;
    }

    private function problem(?int $line, string $message): void
    {
        $this->problems[] = [$line, $message];
    }
}
