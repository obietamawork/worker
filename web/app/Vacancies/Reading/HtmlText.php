<?php

namespace App\Vacancies\Reading;

use DOMDocument;
use DOMNode;

/** Mengubah HTML menjadi teks polos yang enak dibaca: tanpa skrip/menu, satu baris per paragraf atau butir. */
final class HtmlText
{
    private const DROP = ['script', 'style', 'noscript', 'nav', 'header', 'footer', 'svg', 'template'];

    private const BREAK_AFTER = ['p', 'li', 'br', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'tr'];

    private function __construct() {}

    public static function fromHtml(string $html): string
    {
        $doc = self::load($html);

        foreach (self::DROP as $tag) {
            foreach (iterator_to_array($doc->getElementsByTagName($tag)) as $node) {
                $node->parentNode?->removeChild($node);
            }
        }

        foreach (self::BREAK_AFTER as $tag) {
            foreach (iterator_to_array($doc->getElementsByTagName($tag)) as $node) {
                $node->appendChild($doc->createTextNode("\n"));
            }
        }

        $root = $doc->getElementsByTagName('body')->item(0) ?? $doc->documentElement;

        return self::tidy($root instanceof DOMNode ? $root->textContent : '');
    }

    /** Memuat HTML apa adanya; awalan xml encoding menjaga huruf UTF-8 tetap utuh. */
    public static function load(string $html): DOMDocument
    {
        $doc = new DOMDocument;
        if (trim($html) !== '') {
            $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        }

        return $doc;
    }

    public static function tidy(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[^\S\n]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/ *\n */u', "\n", $text) ?? $text;
        $text = preg_replace('/\n{2,}/u', "\n", $text) ?? $text;

        return trim($text);
    }
}
