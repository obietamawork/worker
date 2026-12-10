<?php

namespace App\Http\Requests;

use App\CoverLetter\CoverLetterInput;
use App\CoverLetter\LetterFormat;
use App\CoverLetter\MotivationCode;
use App\CoverLetter\RoleCode;
use App\Models\ProfileSnapshot;
use App\Profile\Profile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class CoverLetterPreviewRequest extends FormRequest
{
    /** Nilai pilihan "Tanpa kalimat motivasi". */
    public const WITHOUT_MOTIVATION = 'tanpa';

    private ?Profile $profile = null;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Profil dicek sebelum validasi, karena daftar lampiran yang sah berasal dari profil.
     */
    protected function prepareForValidation(): void
    {
        $this->profile = ProfileSnapshot::current();

        if ($this->profile === null) {
            throw new HttpResponseException(response()->json([
                'message' => 'Dokumen profil belum diimpor. Buka Pengaturan → Impor ulang dokumen.',
            ], 409));
        }
    }

    public function rules(): array
    {
        return [
            'company' => ['required', 'string', 'max:150'],
            'position' => ['required', 'string', 'max:150'],
            'format' => ['required', Rule::enum(LetterFormat::class)],
            'address' => ['nullable', 'string', 'max:300'],
            'recipient' => ['nullable', 'string', 'max:150'],
            'source' => ['nullable', 'string', 'max:150'],
            'attachments' => ['nullable', 'array'],
            'attachments.*' => ['string', Rule::in($this->profile->availableAttachments())],
            'ad_text' => ['nullable', 'string', 'max:20000'],
            'reason' => ['nullable', 'string', 'max:600'],
            'paragraph' => ['nullable', Rule::enum(RoleCode::class)],
            'motivation' => ['nullable', Rule::in([...array_column(MotivationCode::cases(), 'value'), self::WITHOUT_MOTIVATION])],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => ':Attribute wajib diisi.',
            'string' => ':Attribute harus berupa teks.',
            'array' => ':Attribute tidak valid.',
            'max' => ':Attribute maksimal :max karakter.',
            'attachments.*.in' => 'Lampiran ":input" tidak ada di daftar dokumen berstatus "ada" di DataPribadi.md.',
            'format' => 'Format surat harus Indonesia atau Inggris.',
            'paragraph' => 'Paragraf harus salah satu dari R1-R4.',
            'motivation' => 'Kalimat motivasi harus salah satu dari M1-M7 atau "tanpa".',
        ];
    }

    public function attributes(): array
    {
        return [
            'company' => 'nama perusahaan',
            'position' => 'posisi',
            'format' => 'format surat',
            'address' => 'alamat perusahaan',
            'recipient' => 'penerima',
            'source' => 'sumber lowongan',
            'attachments' => 'lampiran',
            'ad_text' => 'teks iklan',
            'reason' => 'alasan tertarik',
            'paragraph' => 'paragraf',
            'motivation' => 'kalimat motivasi',
        ];
    }

    public function profile(): Profile
    {
        return $this->profile;
    }

    public function toInput(): CoverLetterInput
    {
        return new CoverLetterInput(
            company: $this->validated('company'),
            position: $this->validated('position'),
            format: LetterFormat::from($this->validated('format')),
            address: $this->validated('address'),
            recipient: $this->validated('recipient'),
            source: $this->validated('source'),
            attachments: array_values($this->validated('attachments') ?? []),
            adText: $this->validated('ad_text'),
            reason: $this->validated('reason'),
            paragraph: RoleCode::tryFrom((string) $this->validated('paragraph')),
            motivation: MotivationCode::tryFrom((string) $this->validated('motivation')),
            withoutMotivation: $this->validated('motivation') === self::WITHOUT_MOTIVATION,
        );
    }
}
