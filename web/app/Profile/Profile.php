<?php

namespace App\Profile;

use App\CoverLetter\LetterFormat;
use App\CoverLetter\MotivationCode;
use App\CoverLetter\RoleCode;
use App\Cv\CvLanguage;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * Isi dokumen profil yang sudah diimpor: template surat, paragraf peran, data pribadi, bank jawaban, serta CV dan Resume.
 */
final readonly class Profile
{
    /**
     * @param  array{format_a: string, format_b: string, no_source_sentence: string, paragraphs: array<string, array{id: string, en: string}>, mt_sentence: array{id: string, en: string}, text_a?: string, text_b?: string, motivations?: array<string, array{id: string, en: string}>}  $coverLetter
     *                                                                                                                                                                                                                                                                                                  text_a, text_b, dan motivations tidak ada di snapshot dari sebelum kalimat motivasi ada.
     * @param  array{birth_place_date: string, birth_date: string, address: string, nik?: ?string, attachments: list<array{name: string, available: bool, expires_on: ?string}>}  $dataPribadi
     * @param  ?list<array>  $answerBank  Hasil BankJawabanParser; null untuk snapshot dari sebelum bank jawaban ada.
     * @param  ?array{id: array, en: array, photo: array{mime: string, base64: string}}  $cv  Hasil CvParser untuk CV.md (id)
     *                                                                                        dan Resume.md (en) beserta foto; null untuk snapshot dari sebelum CV ada.
     */
    private function __construct(
        private array $coverLetter,
        private array $dataPribadi,
        private ?array $answerBank,
        private ?array $cv,
    ) {}

    /** @param array{cover_letter: array, data_pribadi: array, bank_jawaban?: ?array, cv?: ?array} $data */
    public static function fromArray(array $data): self
    {
        return new self($data['cover_letter'], $data['data_pribadi'], $data['bank_jawaban'] ?? null, $data['cv'] ?? null);
    }

    /** @return array{cover_letter: array, data_pribadi: array, bank_jawaban: ?array, cv: ?array} */
    public function toArray(): array
    {
        return [
            'cover_letter' => $this->coverLetter,
            'data_pribadi' => $this->dataPribadi,
            'bank_jawaban' => $this->answerBank,
            'cv' => $this->cv,
        ];
    }

    /** CV dan Resume sudah ikut diimpor (snapshot lama tidak memuatnya). */
    public function hasCv(): bool
    {
        return $this->cv !== null;
    }

    /**
     * Hasil CvParser untuk bahasa itu: CV.md untuk ID, Resume.md untuk EN.
     *
     * @throws LogicException kalau snapshot belum memuat CV.
     */
    public function cv(CvLanguage $language): array
    {
        return $this->requireCv()[$language->value];
    }

    /** Foto untuk CV sebagai data URI, misalnya "data:image/jpeg;base64,...". */
    public function cvPhotoDataUri(): string
    {
        $photo = $this->requireCv()['photo'];

        return 'data:'.$photo['mime'].';base64,'.$photo['base64'];
    }

    private function requireCv(): array
    {
        if ($this->cv === null) {
            throw new LogicException('Snapshot profil ini belum memuat CV dan Resume; jalankan Impor ulang.');
        }

        return $this->cv;
    }

    /**
     * Isi BankJawaban.md yang sudah diimpor, atau null kalau snapshot dibuat sebelum bank jawaban ada.
     *
     * @return ?list<array{name: string, groups: list<array{name: ?string, items: list<array{label: string, id: ?string, en: ?string, long: bool, limit: ?int, pending: bool}>}>}>
     */
    public function answerBank(): ?array
    {
        return $this->answerBank;
    }

    /** Jawaban pertama di bank jawaban yang labelnya sama (huruf besar/kecil diabaikan): versi ID, atau EN bila ID kosong. */
    public function answer(string $label): ?string
    {
        $wanted = mb_strtolower(trim($label));

        foreach ($this->answerBank ?? [] as $category) {
            foreach ($category['groups'] ?? [] as $group) {
                foreach ($group['items'] ?? [] as $item) {
                    if (mb_strtolower(trim((string) ($item['label'] ?? ''))) !== $wanted) {
                        continue;
                    }

                    foreach ([$item['id'] ?? null, $item['en'] ?? null] as $value) {
                        if (is_string($value) && trim($value) !== '') {
                            return trim($value);
                        }
                    }

                    return null;
                }
            }
        }

        return null;
    }

    public function template(LetterFormat $format): string
    {
        return $format === LetterFormat::Indonesian
            ? $this->coverLetter['format_a']
            : $this->coverLetter['format_b'];
    }

    public function paragraph(RoleCode $role, LetterFormat $format): string
    {
        return $this->coverLetter['paragraphs'][$role->value][$format->value];
    }

    public function mtSentence(LetterFormat $format): string
    {
        return $this->coverLetter['mt_sentence'][$format->value];
    }

    /** Kalimat motivasi M1-M7 dan template versi teks sudah ikut diimpor (snapshot lama tidak memuatnya). */
    public function hasLetterAddons(): bool
    {
        return isset($this->coverLetter['motivations'], $this->coverLetter['text_a'], $this->coverLetter['text_b']);
    }

    /** @throws LogicException kalau snapshot belum memuat kalimat motivasi. */
    public function motivation(MotivationCode $code, LetterFormat $format): string
    {
        return $this->requireLetterAddons()['motivations'][$code->value][$format->value];
    }

    /**
     * Template versi teks untuk kolom isian di situs karier: A untuk Indonesia, B untuk Inggris.
     *
     * @throws LogicException kalau snapshot belum memuat template versi teks.
     */
    public function textTemplate(LetterFormat $format): string
    {
        $coverLetter = $this->requireLetterAddons();

        return $format === LetterFormat::Indonesian ? $coverLetter['text_a'] : $coverLetter['text_b'];
    }

    private function requireLetterAddons(): array
    {
        if (! $this->hasLetterAddons()) {
            throw new LogicException('Snapshot profil ini belum memuat kalimat motivasi dan versi teks; jalankan Impor ulang.');
        }

        return $this->coverLetter;
    }

    public function noSourceSentence(): string
    {
        return $this->coverLetter['no_source_sentence'];
    }

    public function birthPlaceDate(): string
    {
        return $this->dataPribadi['birth_place_date'];
    }

    public function address(): string
    {
        return $this->dataPribadi['address'];
    }

    public function birthDate(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->dataPribadi['birth_date'])->startOfDay();
    }

    public function nik(): ?string
    {
        return $this->dataPribadi['nik'] ?? null;
    }

    /** @return list<array{name: string, available: bool, expires_on: ?string}> Semua baris lampiran, sesuai urutan di DataPribadi.md. */
    public function attachments(): array
    {
        return $this->dataPribadi['attachments'];
    }

    /** @return list<string> Nama dokumen berstatus "ada", sesuai urutan di DataPribadi.md. */
    public function availableAttachments(): array
    {
        return array_values(array_map(
            fn (array $a) => $a['name'],
            array_filter($this->dataPribadi['attachments'], fn (array $a) => $a['available']),
        ));
    }

    public function expiryOf(string $attachment): ?CarbonImmutable
    {
        foreach ($this->dataPribadi['attachments'] as $a) {
            if ($a['name'] === $attachment) {
                return $a['expires_on'] === null ? null : CarbonImmutable::parse($a['expires_on'])->startOfDay();
            }
        }

        return null;
    }
}
