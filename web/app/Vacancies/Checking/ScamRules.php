<?php

namespace App\Vacancies\Checking;

/**
 * Tanda bahaya penipuan berbasis aturan, gratis dan tanpa AI (rancangan Plan 5 4.6). Dihitung saat ditampilkan
 * dari isi iklan, jadi lowongan lama ikut. Kalimat penyangkalan seperti "tidak dipungut biaya" tidak memicu.
 */
final class ScamRules
{
    public const FEE = 'Diminta membayar biaya';

    public const TRAVEL = 'Wajib memesan tiket/penginapan tertentu';

    public const STATE_EMAIL = 'Mengaku BUMN tetapi memakai email gratis';

    public const WHATSAPP = 'Lamaran hanya lewat WhatsApp';

    private const QUOTE_MAX = 300;

    private const FEE_PATTERN = '/(?:biaya|uang|dana)\s+(?:pelatihan|training|seragam|administrasi|pendaftaran|registrasi|medical|tes\b|psikotes)'
        .'|(?:training|registration|administration|application|processing)\s+fee'
        .'|(?:bayar|membayar|transfer|mentransfer)\s+(?:biaya|uang|dana)/iu';

    /**
     * Kalimat penyangkalan atau peringatan penipuan ("tidak memungut biaya", "There is no application fee",
     * "Waspada penipuan yang meminta biaya"): iklan sah sering memuatnya, jadi tidak boleh ditandai. Negasinya harus
     * langsung mengenai biaya; kata lepas seperti "bukan penipuan" atau "gratis" tidak cukup.
     */
    private const DENIAL = '/\b(?:tidak|tak|tanpa)\s+(?:(?:pernah|akan|ada)\s+)?(?:dipungut|memungut|dikenakan|mengenakan|meminta|menarik|ditarik|membebankan|dibebankan|biaya|bayar'
        .'|(?:perlu|wajib|harus)\s+(?:membayar|bayar|mentransfer|transfer))'
        .'|\bjangan\s+(?:pernah\s+)?(?:membayar|bayar|mentransfer|transfer|mengirim(?:kan)?\s+uang)'
        .'|\b(?:waspada|hati-hati|berhati-hati(?:lah)?)\s+(?:terhadap\s+|dengan\s+|atas\s+)?(?:segala\s+(?:bentuk\s+)?)?(?:penipuan|oknum|pihak|modus)|\bmengatasnamakan\b|\bbeware\s+of\b'
        .'|bebas\s+biaya|ditanggung\s+(?:oleh\s+)?(?:perusahaan|kantor|kami)|dibiayai\s+(?:oleh\s+)?perusahaan'
        .'|free\s+of\s+charge|\b(?:never|not|no|don\'t|won\'t)\s+(?:[\w-]+\s+){0,3}?(?:fees?|charges?|payments?|ask|asks|request|requests|charge|collect)\b'
        .'|paid\s+by\s+(?:the\s+)?company|covered\s+by/iu';

    /** Nominal atau nomor rekening berarti ada perintah bayar sungguhan, walau kalimatnya juga memuat penyangkalan. */
    private const PAYMENT_DETAIL = '/(?:\bRp\.?|\bIDR|\$|\bUSD)\s?\d|\bno(?:mor)?\.?\s*rek(?:ening)?\b/iu';

    private const TRAVEL_PATTERN = '/(?:tiket|penginapan|hotel|akomodasi|travel)[^.!?\n]{0,60}?(?:wajib|harus)\s+(?:di)?(?:pesan|memesan|beli|membeli|booking|reservasi)'
        .'|(?:wajib|harus)\s+(?:memesan|membeli|booking|reservasi|melakukan\s+(?:pemesanan|reservasi))[^.!?\n]{0,60}?(?:tiket|penginapan|hotel|travel|akomodasi)/iu';

    private const STATE_CLAIM = '/\bBUMN\b|\bPersero\b/iu';

    private const FREE_EMAIL = '/[\w.+-]+@(?:gmail|yahoo|ymail|hotmail|outlook|live|aol|rocketmail)\.(?:com|co\.id|co\.uk)\b/iu';

    private const ANY_EMAIL = '/[\w.+-]+@[\w-]+(?:\.[\w-]+)+/u';

    private const WHATSAPP_APPLY = '/(?:kirim|kirimkan|lamaran|lamar|daftar|cv)\b[^.!?\n]{0,40}?(?:whats\s*app|\bwa\b)'
        .'|(?:whats\s*app|\bwa\b)[^.!?\n]{0,30}?(?:kirim|lamaran|daftar|cv)\b/iu';

    /** Kalimat yang menyangkal biaya atau memperingatkan penipuan; dipakai juga untuk tanda dari AI. */
    public function isDenial(string $sentence): bool
    {
        return preg_match(self::DENIAL, $sentence) === 1 && preg_match(self::PAYMENT_DETAIL, $sentence) !== 1;
    }

    /** @return list<array{flag: string, quote: string}> */
    public function flags(?string $adText): array
    {
        if ($adText === null || trim($adText) === '') {
            return [];
        }

        $hasEmail = preg_match(self::ANY_EMAIL, $adText) === 1;
        $stateClaim = preg_match(self::STATE_CLAIM, $adText) === 1;

        $flags = [];
        foreach ($this->sentences($adText) as $sentence) {
            $found = match (true) {
                preg_match(self::FEE_PATTERN, $sentence) === 1 && ! $this->isDenial($sentence) => self::FEE,
                preg_match(self::TRAVEL_PATTERN, $sentence) === 1 => self::TRAVEL,
                $stateClaim && preg_match(self::FREE_EMAIL, $sentence) === 1 => self::STATE_EMAIL,
                ! $hasEmail && preg_match(self::WHATSAPP_APPLY, $sentence) === 1 => self::WHATSAPP,
                default => null,
            };
            if ($found !== null && ! isset($flags[$found])) {
                $flags[$found] = ['flag' => $found, 'quote' => mb_substr($sentence, 0, self::QUOTE_MAX)];
            }
        }

        return array_values($flags);
    }

    /** @return list<string> kalimat iklan dengan spasi dirapikan */
    private function sentences(string $text): array
    {
        $sentences = [];
        foreach (preg_split('/(?<=[.!?])\s+|\R+/u', $text) ?: [] as $sentence) {
            $sentence = trim(preg_replace('/\s+/u', ' ', $sentence) ?? '');
            if ($sentence !== '') {
                $sentences[] = $sentence;
            }
        }

        return $sentences;
    }
}
