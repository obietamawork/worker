<?php

namespace App\Cv;

use Illuminate\Support\HtmlString;

/**
 * Teks dari CV.md/Resume.md menjadi HTML yang aman untuk PDF.
 * Semua teks di-escape lebih dulu; satu-satunya format yang dikenali adalah **tebal**.
 */
final class CvText
{
    public static function html(string $text): HtmlString
    {
        return new HtmlString((string) preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', e($text)));
    }

    /** Satu item kontak: email dan alamat LinkedIn/GitHub menjadi tautan, sisanya teks biasa. */
    public static function contact(string $item): HtmlString
    {
        $escaped = e($item);

        if (filter_var($item, FILTER_VALIDATE_EMAIL) !== false) {
            return new HtmlString('<a href="mailto:'.$escaped.'">'.$escaped.'</a>');
        }

        if (preg_match('#^(www\.)?(linkedin\.com|github\.com)/\S+$#i', $item)) {
            return new HtmlString('<a href="https://'.$escaped.'">'.$escaped.'</a>');
        }

        return new HtmlString($escaped);
    }
}
