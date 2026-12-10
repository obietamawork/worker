<?php

namespace App\Profile;

use App\Models\ProfileSnapshot;
use App\Profile\Parsing\BankJawabanParser;
use App\Profile\Parsing\CoverLetterParser;
use App\Profile\Parsing\CvParser;
use App\Profile\Parsing\DataPribadiParser;
use App\Profile\Parsing\ProfileParseException;
use Illuminate\Support\Facades\DB;

/**
 * Membaca CoverLetter.md, DataPribadi.md, BankJawaban.md, CV.md, Resume.md, dan foto_3x4.jpg,
 * lalu menyimpannya sebagai satu snapshot.
 */
final class ProfileImporter
{
    private const COVER_LETTER = 'CoverLetter.md';

    private const DATA_PRIBADI = 'DataPribadi.md';

    private const BANK_JAWABAN = 'BankJawaban.md';

    private const CV = 'CV.md';

    private const RESUME = 'Resume.md';

    private const PHOTO = 'foto_3x4.jpg';

    private const PHOTO_MAX_BYTES = 2 * 1024 * 1024;

    public function __construct(
        private readonly CoverLetterParser $coverLetterParser,
        private readonly DataPribadiParser $dataPribadiParser,
        private readonly BankJawabanParser $bankJawabanParser,
        private readonly CvParser $cvParser,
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
        $cv = $this->parseFile($dir, self::CV, fn (string $md) => $this->cvParser->parse($md, self::CV), $problems);
        $resume = $this->parseFile($dir, self::RESUME, fn (string $md) => $this->cvParser->parse($md, self::RESUME), $problems);
        $photo = $this->readPhoto($dir, $problems);

        if ($problems !== []) {
            throw new ProfileImportException($problems);
        }

        return Profile::fromArray([
            'cover_letter' => $coverLetter,
            'data_pribadi' => $dataPribadi,
            'bank_jawaban' => $bankJawaban,
            'cv' => ['id' => $cv, 'en' => $resume, 'photo' => $photo],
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

    /**
     * Foto untuk CV: wajib ada, JPEG atau PNG, paling besar 2 MB.
     *
     * @param  list<string>  $problems
     * @return ?array{mime: string, base64: string}
     */
    private function readPhoto(string $dir, array &$problems): ?array
    {
        $path = rtrim($dir, '/').'/'.self::PHOTO;

        if (! is_file($path) || ! is_readable($path)) {
            $problems[] = self::PHOTO." tidak ditemukan di folder {$dir}. Foto ini dipakai di CV.";

            return null;
        }

        if (filesize($path) > self::PHOTO_MAX_BYTES) {
            $problems[] = self::PHOTO.' lebih dari 2 MB. Perkecil ukurannya dulu.';

            return null;
        }

        $bytes = (string) file_get_contents($path);
        $info = @getimagesizefromstring($bytes);
        $mime = is_array($info) ? $info['mime'] : null;

        if (! in_array($mime, ['image/jpeg', 'image/png'], true)) {
            $problems[] = self::PHOTO.' bukan gambar JPEG atau PNG.';

            return null;
        }

        return ['mime' => $mime, 'base64' => base64_encode($bytes)];
    }
}
