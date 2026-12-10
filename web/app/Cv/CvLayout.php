<?php

namespace App\Cv;

use App\CoverLetter\PdfText;

/**
 * Menerapkan versi ke hasil CvParser.
 *
 * Versi Bisnis mengganti judul, isi bagian pertama (Profil/Summary, menurut urutan di file),
 * dan urutan bagian kalau "Urutan bagian" diisi. Versi Bisnis sendiri tidak pernah ikut keluar.
 */
final class CvLayout
{
    /**
     * @return array{name: string, title: string, contacts: list<list<string>>, sections: list<array{title: string, blocks: list<array>}>}
     */
    public static function apply(array $parsed, CvVariant $variant): array
    {
        $doc = [
            'name' => $parsed['name'],
            'title' => $parsed['title'],
            'contacts' => $parsed['contacts'],
            'sections' => $parsed['sections'],
        ];

        if ($variant === CvVariant::Business) {
            $business = $parsed['business'];
            $doc['title'] = $business['title'];

            if ($doc['sections'] !== []) {
                $doc['sections'][0]['blocks'] = $business['profile'];
            }

            if ($business['order'] !== null) {
                $byTitle = array_column($doc['sections'], null, 'title');
                $doc['sections'] = array_values(array_filter(
                    array_map(fn (string $title) => $byTitle[$title] ?? null, $business['order']),
                ));
            }
        }

        array_walk_recursive($doc, function (mixed &$value): void {
            if (is_string($value)) {
                $value = PdfText::stripInvisible($value);
            }
        });

        return $doc;
    }
}
