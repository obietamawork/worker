<?php

namespace App\Profile;

use App\CoverLetter\LetterFormat;
use App\CoverLetter\RoleCode;
use Carbon\CarbonImmutable;

/**
 * Isi dokumen profil yang sudah diimpor: template surat, paragraf peran, data pribadi, dan bank jawaban.
 */
final readonly class Profile
{
    /**
     * @param  array{format_a: string, format_b: string, no_source_sentence: string, paragraphs: array<string, array{id: string, en: string}>, mt_sentence: array{id: string, en: string}}  $coverLetter
     * @param  array{birth_place_date: string, birth_date: string, address: string, nik?: ?string, attachments: list<array{name: string, available: bool, expires_on: ?string}>}  $dataPribadi
     * @param  ?list<array>  $answerBank  Hasil BankJawabanParser; null untuk snapshot dari sebelum bank jawaban ada.
     */
    private function __construct(
        private array $coverLetter,
        private array $dataPribadi,
        private ?array $answerBank,
    ) {}

    /** @param array{cover_letter: array, data_pribadi: array, bank_jawaban?: ?array} $data */
    public static function fromArray(array $data): self
    {
        return new self($data['cover_letter'], $data['data_pribadi'], $data['bank_jawaban'] ?? null);
    }

    /** @return array{cover_letter: array, data_pribadi: array, bank_jawaban: ?array} */
    public function toArray(): array
    {
        return [
            'cover_letter' => $this->coverLetter,
            'data_pribadi' => $this->dataPribadi,
            'bank_jawaban' => $this->answerBank,
        ];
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
