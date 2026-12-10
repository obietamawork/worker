<?php

namespace App\Vacancies\Watching;

use App\Vacancies\Fetch\UrlNormalizer;
use App\Vacancies\Reading\HtmlText;
use DOMXPath;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Throwable;

/**
 * Mengumpulkan link lowongan dari halaman karier perusahaan pantauan (rancangan Plan 4 5.4):
 * hanya di host yang sama, dari JSON-LD dan dari link yang jalurnya atau teksnya tampak seperti lowongan.
 */
final class LinkCollector
{
    private const MAX_LINKS = 50;

    private const PATH_WORDS = '/job|jobs|career|karir|lowongan|loker|vacanc|position|opening|requisition/i';

    private const TEXT_WORDS = '/engineer|developer|programmer|software|sales|business development|management trainee|trainee|marketing|analyst|research/i';

    /** "IT" hanya sebagai kata utuh berhuruf besar, supaya "Submit" atau "visit" tidak ikut. */
    private const TEXT_IT = '/\bIT\b/';

    /** @return list<string> */
    public function collect(string $html, string $pageUrl): array
    {
        $page = UrlNormalizer::normalize($pageUrl);
        if ($page === null) {
            return [];
        }

        $doc = HtmlText::load($html);
        $xpath = new DOMXPath($doc);
        $base = $this->base($xpath, $pageUrl);
        $pagePath = (string) parse_url($page, PHP_URL_PATH);
        $host = $this->host($page);

        $links = [];
        $add = function (string $href) use (&$links, $base, $page, $host): void {
            $url = $this->absolute($base, $href);
            if ($url === null || $url === $page || in_array($url, $links, true) || $this->host($url) !== $host) {
                return;
            }
            $links[] = $url;
        };

        foreach ($this->jsonLdUrls($xpath) as $href) {
            $add($href);
        }

        foreach ($xpath->query('//a[@href]') ?: [] as $a) {
            $href = trim((string) $a->attributes?->getNamedItem('href')?->nodeValue);
            $url = $this->absolute($base, $href);
            if ($url === null) {
                continue;
            }
            $path = (string) parse_url($url, PHP_URL_PATH);
            $text = trim($a->textContent);
            $looksLikeJob = (strlen($path) > strlen($pagePath) && preg_match(self::PATH_WORDS, $path))
                || preg_match(self::TEXT_WORDS, $text) || preg_match(self::TEXT_IT, $text);
            if ($looksLikeJob) {
                $add($href);
            }
        }

        return array_slice($links, 0, self::MAX_LINKS);
    }

    /** @return list<string> */
    private function jsonLdUrls(DOMXPath $xpath): array
    {
        $urls = [];
        foreach ($xpath->query('//script') ?: [] as $script) {
            if (strtolower(trim((string) $script->attributes?->getNamedItem('type')?->nodeValue)) !== 'application/ld+json') {
                continue;
            }
            $data = json_decode(trim($script->textContent), true);
            if (is_array($data)) {
                $this->walk($data, $urls);
            }
        }

        return $urls;
    }

    /**
     * @param  array<mixed>  $node
     * @param  list<string>  $urls
     */
    private function walk(array $node, array &$urls): void
    {
        if (array_is_list($node)) {
            foreach ($node as $item) {
                if (is_array($item)) {
                    $this->walk($item, $urls);
                }
            }

            return;
        }

        $types = (array) ($node['@type'] ?? []);
        if (in_array('JobPosting', $types, true) && is_string($node['url'] ?? null)) {
            $urls[] = $node['url'];
        }
        if (in_array('ItemList', $types, true) && is_array($node['itemListElement'] ?? null)) {
            foreach ($node['itemListElement'] as $element) {
                if (! is_array($element)) {
                    continue;
                }
                $url = $element['url'] ?? (is_array($element['item'] ?? null) ? ($element['item']['url'] ?? null) : ($element['item'] ?? null));
                if (is_string($url)) {
                    $urls[] = $url;
                }
            }
        }
        if (is_array($node['@graph'] ?? null)) {
            $this->walk($node['@graph'], $urls);
        }
    }

    private function base(DOMXPath $xpath, string $pageUrl): string
    {
        $href = trim((string) $xpath->query('//base/@href')?->item(0)?->nodeValue);

        return $href !== '' ? ($this->resolve($pageUrl, $href) ?? $pageUrl) : $pageUrl;
    }

    private function absolute(string $base, string $href): ?string
    {
        if ($href === '' || str_starts_with($href, '#')) {
            return null;
        }
        $resolved = $this->resolve($base, $href);

        return $resolved === null ? null : UrlNormalizer::normalize($resolved);
    }

    private function resolve(string $base, string $href): ?string
    {
        try {
            return (string) UriResolver::resolve(new Uri($base), new Uri($href));
        } catch (Throwable) {
            return null;
        }
    }

    private function host(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }
}
