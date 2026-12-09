<?php

namespace App\Profile;

use App\Models\ProfileSnapshot;
use App\Profile\Parsing\BankJawabanParser;
use App\Profile\Parsing\CoverLetterParser;
use App\Profile\Parsing\DataPribadiParser;
use App\Profile\Parsing\ProfileParseException;
use Illuminate\Support\Facades\DB;

/**
 * Membaca CoverLetter.md, DataPribadi.md, dan BankJawaban.md, lalu menyimpannya sebagai satu snapshot.
 */
final class ProfileImporter
{
    private const COVER_LETTER = 'CoverLetter.md';

    private const DATA_PRIBADI = 'DataPribadi.md';

    private const BANK_JAWABAN = 'BankJawaban.md';

    public function __construct(
        private readonly CoverLetterParser $coverLetterParser,
        private readonly DataPribadiParser $dataPribadiParser,
        private readonly BankJawabanParser $bankJawabanParser,
    ) {}

    /**
     * Membaca dokumen tanpa menyimpan apa pun.
     *
     * @throws ProfileImportException
     */
    public function read(string $dir): Profile
    {
        if (! is_dir($dir)) {
            throw new ProfileImportException([
                "Folder dokumen profil tidak ditemukan: {$dir}. Pastikan folder docs/profil ada dan container dijalankan dari folder proyek.",
            ]);
        }

        $problems = [];
        $coverLetter = $this->parseFile($dir, self::COVER_LETTER, $this->coverLetterParser->parse(...), $problems);
        $dataPribadi = $this->parseFile($dir, self::DATA_PRIBADI, $this->dataPribadiParser->parse(...), $problems);
        $bankJawaban = $this->parseFile($dir, self::BANK_JAWABAN, $this->bankJawabanParser->parse(...), $problems);

        if ($problems !== []) {
            throw new ProfileImportException($problems);
        }

        return Profile::fromArray([
            'cover_letter' => $coverLetter,
            'data_pribadi' => $dataPribadi,
            'bank_jawaban' => $bankJawaban,
        ]);
    }

    /**
     * Membaca dokumen lalu menyimpannya sebagai snapshot terbaru.
     * Kalau ada masalah, snapshot lama tidak berubah.
     *
     * @throws ProfileImportException
     */
    public function import(string $dir): Profile
    {
        $profile = $this->read($dir);

        DB::transaction(fn () => ProfileSnapshot::create([
            'data' => $profile->toArray(),
            'imported_at' => now(),
        ]));

        return $profile;
    }

    /**
     * @param  callable(string): array  $parse
     * @param  list<string>  $problems
     */
    private function parseFile(string $dir, string $file, callable $parse, array &$problems): ?array
    {
        $path = rtrim($dir, '/').'/'.$file;

        if (! is_file($path) || ! is_readable($path)) {
            $problems[] = "{$file} tidak ditemukan di folder {$dir}";

            return null;
        }

        try {
            return $parse(file_get_contents($path));
        } catch (ProfileParseException $e) {
            array_push($problems, ...$e->problems());

            return null;
        }
    }
}
