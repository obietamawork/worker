<?php

namespace App\Vacancies\Analysis;

use App\Cv\CvLanguage;
use App\Profile\Profile;

/**
 * Ringkasan profil profesional yang boleh dikirim ke OpenRouter (rancangan Plan 5 4.3): program studi, IPK,
 * tahun lulus, dan bagian CV yang judulnya ada di daftar izin. Nama, baris kontak, dan Data Pribadi tidak
 * pernah ikut; email, URL, nomor telepon, dan 16 digit beruntun di dalam bagian dihapus.
 */
final class ProfileDigest
{
    /** CV sungguhan pemilik ±7.800 karakter; 4.000 memotong Keahlian (temuan data sungguhan Plan 5). */
    public const MAX = 8000;

    private const ANSWERS = ['Program studi', 'IPK', 'Tahun lulus'];

    private const ALLOWED_SECTION = '/profil|summary|pendidikan|education|pengalaman|experience|proyek|project|sertifikasi|certification|keahlian|skill'
        .'|organisasi|organization|pengabdian|community|prestasi|penghargaan|award|achievement|pelatihan|training|publikasi|publication/iu';

    /** Judul yang menandai data pribadi selalu ditolak, walau memuat kata izin seperti "profil". */
    private const DENIED_SECTION = '/pribadi|personal|biodata|kontak|contact|data\s+diri/iu';

    private const SCRUB = [
        '/[\w.+-]+@[\w-]+(?:\.[\w-]+)+/u',
        '#\b(?:https?://|www\.)\S+#iu',
        // Telepon: +62…, (0271) 123456, 08 1234 5678, 0-812-…. Bulan-tahun seperti "05 2020 - 06 2024" dibiarkan,
        // kecuali diikuti deret angka lain (mis. "08 2020 1234"), karena itu lebih mirip nomor.
        '/(?:\+62|\(0\d{2,4}\))[\d\s().-]{5,}\d|(?<![\w])(?!(?:0[1-9]|1[0-2])[\s\/.-]+(?:19|20)\d{2}(?![\s().-]*\d{3}))0[\d\s().-]{6,}\d/u',
        '/\b\d{16}\b/u',
    ];

    /** Domain dengan atau tanpa jalur (budicontoh.dev, x.vercel.app, budi.github.io/porto); nama teknologi di KEEP dibiarkan. */
    private const DOMAIN = '#\b[a-z0-9-]+(?:\.[a-z0-9-]+)*\.(?:com|id|io|dev|net|org|me|app|co|xyz|site|tech|online|web|page|link|biz|info|ai|to)\b(?:/\S*)?#iu';

    private const KEEP = ['asp.net', 'ado.net', 'vb.net', 'socket.io', 'draw.io'];

    public function from(Profile $profile): ?string
    {
        $lines = [];
        foreach (self::ANSWERS as $label) {
            $answer = $profile->answer($label);
            if ($answer !== null && trim($answer) !== '') {
                $lines[] = $label.': '.trim($answer);
            }
        }

        if ($profile->hasCv()) {
            $cv = $profile->cv(CvLanguage::Indonesian);
            foreach ($cv['sections'] ?? [] as $section) {
                $title = trim((string) ($section['title'] ?? ''));
                if ($title === '' || ! preg_match(self::ALLOWED_SECTION, $title) || preg_match(self::DENIED_SECTION, $title)) {
                    continue;
                }
                $body = $this->blocks($section['blocks'] ?? []);
                if ($body !== []) {
                    $lines[] = '';
                    $lines[] = '## '.$title;
                    array_push($lines, ...$body);
                }
            }
        }

        if ($lines === []) {
            return null;
        }

        $text = $this->scrub(implode("\n", $lines), $profile->hasCv() ? (string) ($cv['name'] ?? '') : '');

        return mb_substr(trim($text), 0, self::MAX);
    }

    /**
     * @param  list<array>  $blocks
     * @return list<string>
     */
    private function blocks(array $blocks): array
    {
        $lines = [];
        foreach ($blocks as $block) {
            match ($block['type'] ?? null) {
                'paragraph' => array_push($lines, ...array_map($this->plain(...), $block['lines'] ?? [])),
                'bullets' => array_push($lines, ...array_map(fn ($item) => '- '.$this->plain($item), $block['items'] ?? [])),
                'entry' => array_push($lines, ...$this->entry($block)),
                default => null,
            };
        }

        return array_values(array_filter($lines, fn (string $line) => trim($line, " -\t") !== ''));
    }

    /** @return list<string> */
    private function entry(array $block): array
    {
        $date = trim((string) ($block['date'] ?? ''));
        $lines = [$this->plain($block['title'] ?? '').($date !== '' ? ' | '.$this->plain($date) : '')];
        if (is_string($block['subtitle'] ?? null) && trim($block['subtitle']) !== '') {
            $lines[] = $this->plain($block['subtitle']);
        }

        return $lines;
    }

    private function plain(mixed $text): string
    {
        return trim(str_replace('**', '', (string) $text));
    }

    private function scrub(string $text, string $name): string
    {
        $text = preg_replace(self::SCRUB, '', $text) ?? '';
        $text = preg_replace_callback(self::DOMAIN, fn (array $m) => in_array(mb_strtolower($m[0]), self::KEEP, true) ? $m[0] : '', $text) ?? '';
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($words !== []) {
            // Nama juga ditulis tanpa spasi di akun dan alamat: budicontoh, budi_contoh, budi.contoh.
            $text = preg_replace('/'.implode('[\s._-]*', array_map(fn ($w) => preg_quote($w, '/'), $words)).'/iu', '[nama]', $text) ?? '';
        }

        // Sisa tanda baca dari kontak yang dihapus, mis. "Hubungi , , atau  dan ."
        return preg_replace('/[ \t]{2,}/u', ' ', $text) ?? '';
    }
}
