<?php

namespace App\Vacancies\Reading;

use Carbon\CarbonImmutable;
use DOMXPath;
use Throwable;

/**
 * Membaca halaman lowongan gratis (rancangan Plan 4 5.4): data terstruktur schema.org JobPosting bila ada,
 * kalau tidak judul og/h1 dan teks halaman.
 */
final class PageReader
{
    private const MAX_TEXT = 20000;

    private const TIMEZONE = 'Asia/Jakarta';

    private const UNITS = ['HOUR' => 'per jam', 'DAY' => 'per hari', 'WEEK' => 'per minggu', 'MONTH' => 'per bulan', 'YEAR' => 'per tahun'];

    public function read(string $html, ?string $fallbackTitle = null): ReadPage
    {
        $doc = HtmlText::load($html);
        $xpath = new DOMXPath($doc);
        $posting = $this->jobPosting($xpath);

        $siteName = $this->meta($xpath, 'og:site_name');
        // og:title atau h1 yang hanya berisi nama situs (seperti career.djarum.com) bukan judul lowongan.
        $notSiteName = fn (?string $title) => $title !== null && $siteName !== null && mb_strtolower($title) === mb_strtolower($siteName) ? null : $title;
        $fallbackPosition = $notSiteName($this->meta($xpath, 'og:title')) ?? $notSiteName($this->firstH1($xpath)) ?? $this->clean($fallbackTitle);

        if ($posting === null) {
            return new ReadPage(
                position: $fallbackPosition,
                company: $siteName,
                location: null,
                employmentType: null,
                salary: null,
                deadline: null,
                postedOn: null,
                adText: $this->cut(HtmlText::fromHtml($html)),
                structured: false,
            );
        }

        $description = is_string($posting['description'] ?? null) ? $posting['description'] : '';
        if ($description !== '' && ! str_contains($description, '<') && str_contains($description, '&lt;')) {
            $description = html_entity_decode($description, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        $adText = $description !== '' ? HtmlText::fromHtml($description) : '';

        return new ReadPage(
            position: $this->clean($posting['title'] ?? null) ?? $fallbackPosition,
            company: $this->company($posting['hiringOrganization'] ?? null),
            location: $this->location($posting['jobLocation'] ?? null),
            employmentType: $this->employmentType($posting['employmentType'] ?? null),
            salary: $this->salary($posting['baseSalary'] ?? null),
            deadline: $this->date($posting['validThrough'] ?? null),
            postedOn: $this->date($posting['datePosted'] ?? null),
            adText: $this->cut($adText !== '' ? $adText : HtmlText::fromHtml($html)),
            structured: true,
        );
    }

    /** @return ?array<string, mixed> */
    private function jobPosting(DOMXPath $xpath): ?array
    {
        foreach ($xpath->query('//script') ?: [] as $script) {
            $type = strtolower(trim((string) $script->attributes?->getNamedItem('type')?->nodeValue));
            if ($type !== 'application/ld+json') {
                continue;
            }

            $json = trim($script->textContent);
            $data = json_decode($json, true);
            if (! is_array($data)) {
                // Beberapa situs menaruh baris baru mentah di dalam string JSON.
                $data = json_decode(preg_replace('/[\x00-\x1F]+/', ' ', $json) ?? '', true);
            }
            if (! is_array($data)) {
                continue;
            }

            foreach ($this->nodes($data) as $node) {
                $types = (array) ($node['@type'] ?? []);
                if (in_array('JobPosting', $types, true)) {
                    return $node;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function nodes(array $data): array
    {
        if (array_is_list($data)) {
            $nodes = [];
            foreach ($data as $item) {
                if (is_array($item)) {
                    array_push($nodes, ...$this->nodes($item));
                }
            }

            return $nodes;
        }

        $nodes = [$data];
        if (is_array($data['@graph'] ?? null)) {
            array_push($nodes, ...$this->nodes($data['@graph']));
        }

        return $nodes;
    }

    private function company(mixed $organization): ?string
    {
        if (is_array($organization) && array_is_list($organization)) {
            $organization = $organization[0] ?? null;
        }

        return is_array($organization) ? $this->clean($organization['name'] ?? null) : $this->clean($organization);
    }

    private function location(mixed $location): ?string
    {
        if (is_array($location) && array_is_list($location)) {
            $location = $location[0] ?? null;
        }
        if (! is_array($location)) {
            return $this->clean($location);
        }

        $address = $location['address'] ?? null;
        if (! is_array($address)) {
            return $this->clean($address);
        }

        $parts = array_filter([$this->clean($address['addressLocality'] ?? null), $this->clean($address['addressRegion'] ?? null)]);

        return $parts === [] ? null : implode(', ', array_unique($parts));
    }

    private function employmentType(mixed $type): ?string
    {
        $types = array_filter(array_map(fn ($t) => $this->clean($t), (array) $type));

        return $types === [] ? null : implode(', ', $types);
    }

    private function salary(mixed $salary): ?string
    {
        if (! is_array($salary)) {
            return null;
        }

        $value = $salary['value'] ?? null;
        $unit = $salary['unitText'] ?? null;
        if (is_array($value)) {
            $unit = $value['unitText'] ?? $unit;
            $min = $this->number($value['minValue'] ?? $value['value'] ?? null);
            $max = $this->number($value['maxValue'] ?? null);
        } else {
            $min = $this->number($value);
            $max = null;
        }

        if ($min === null && $max === null) {
            return null;
        }

        $currency = strtoupper(is_string($salary['currency'] ?? null) ? $salary['currency'] : 'IDR');
        $format = fn (int $n) => $currency === 'IDR' ? 'Rp'.number_format($n, 0, ',', '.') : number_format($n, 0, ',', '.');
        $range = implode(' - ', array_map($format, array_values(array_unique(array_filter([$min, $max])))));
        $text = $currency === 'IDR' ? $range : $currency.' '.$range;
        $suffix = self::UNITS[strtoupper(is_string($unit) ? $unit : '')] ?? null;

        return $suffix === null ? $text : $text.' '.$suffix;
    }

    private function number(mixed $value): ?int
    {
        if (is_string($value)) {
            $value = str_replace([',', ' '], '', $value);
        }

        return is_numeric($value) && (float) $value > 0 ? (int) round((float) $value) : null;
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, self::TIMEZONE)->setTimezone(self::TIMEZONE)->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }

    private function meta(DOMXPath $xpath, string $property): ?string
    {
        $node = $xpath->query("//meta[@property='{$property}' or @name='{$property}']/@content")?->item(0);

        return $this->clean($node?->nodeValue);
    }

    private function firstH1(DOMXPath $xpath): ?string
    {
        return $this->clean($xpath->query('//h1')?->item(0)?->textContent);
    }

    private function clean(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = HtmlText::tidy(str_replace("\n", ' ', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return $value === '' ? null : $value;
    }

    private function cut(string $text): string
    {
        return mb_substr($text, 0, self::MAX_TEXT);
    }
}
