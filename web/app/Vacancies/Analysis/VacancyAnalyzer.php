<?php

namespace App\Vacancies\Analysis;

use App\Ai\AiCallException;
use App\Ai\AiStopException;
use App\Ai\OpenRouterChat;
use App\Models\AiCall;
use App\Models\Vacancy;
use App\Models\VacancyAnalysis;
use App\Settings\AiSettings;

/**
 * Satu analisis AI untuk satu lowongan (rancangan Plan 5): ringkasan profil + isi iklan dikirim sekali,
 * jawabannya divalidasi AnalysisValidator, lalu disimpan. Biaya selalu dicatat di ai_calls.
 */
final class VacancyAnalyzer
{
    public const AD_MAX = 8000;

    private const SYSTEM = <<<'TXT'
Anda menilai satu iklan lowongan untuk satu pelamar. Jawab hanya JSON sesuai schema.

Aturan kutipan: lokasi, gaji, batas_waktu_kutipan, jurusan_diminta, fakta_perusahaan, dan setiap kutipan tanda_penipuan harus disalin PERSIS dari teks iklan, kata demi kata, tanpa diterjemahkan, diringkas, atau ditambah. Kalau tidak ada di iklan, isi null (atau daftar kosong).

Angka (ipk_min, usia_maks, pengalaman_min_tahun, lulus_dari, lulus_sampai) hanya yang tertulis di iklan; kalau tidak disebut, null. pengalaman_min_tahun 0 hanya kalau iklan menyebut lulusan baru/fresh graduate diterima. Tahun lulus dengan satu batas saja: isi sisi yang disebut, sisi lain null.

jurusan_diminta: kutipan yang menyebut program studi, jurusan, gelar, atau bidang pendidikan (mis. "S1 Informatika"). Keahlian, bahasa pemrograman, atau alat bukan jurusan. Null kalau iklan tidak menyebut jurusan.

jurusan_cocok: "ya" kalau program studi pelamar termasuk yang diminta, "tidak" kalau jelas tidak termasuk, "ragu" kalau tidak yakin atau iklan tidak menyebut jurusan.

tanda_penipuan: hanya hal yang mencurigakan bagi pencari kerja, misalnya diminta membayar biaya, wajib memesan travel/penginapan tertentu, gaji tidak wajar untuk posisi dan syaratnya, atau kontak yang tidak resmi. Kosongkan kalau tidak ada.

kategori_peran dan skor 0-100: seberapa cocok pelamar untuk posisi ini. alasan_skor maksimal 2 kalimat dan hanya boleh merujuk fakta yang ada di profil pelamar.

fakta_perusahaan: kutipan pendek (paling banyak 30 kata) tentang PERUSAHAAN itu sendiri, misalnya produk, layanan, pelanggan, industri, skala, pencapaian, atau misinya; bukan tugas atau syarat posisi. Kalau kalimatnya juga memuat tugas posisi, kutip hanya bagian tentang perusahaan. Null kalau iklan tidak memuat fakta seperti itu.

kalimat_id dan kalimat_en: satu kalimat surat lamaran (orang pertama, maksimal 35 kata) yang menghubungkan fakta_perusahaan dengan satu pengalaman, proyek, atau teknologi nyata dari profil pelamar. Jangan mengulang tugas pekerjaan dari iklan, jangan memuji secara umum (mis. "perusahaan terkemuka"), jangan menyebut nama pelamar, dan jangan menambah fakta yang tidak ada di profil. Null kalau fakta_perusahaan null.
TXT;

    public function __construct(
        private OpenRouterChat $chat,
        private AnalysisValidator $validator,
    ) {}

    /**
     * Galat panggilan biasa disimpan sebagai analisis 'gagal'. AiStopException (key ditolak, saldo habis)
     * dilempar ulang dan analisis lama tidak diubah, karena bukan kesalahan lowongan ini.
     *
     * @throws AiStopException
     */
    public function analyze(Vacancy $v, string $digest, AiSettings $settings, ?int $runId = null): VacancyAnalysis
    {
        $adText = mb_substr((string) $v->ad_text, 0, self::AD_MAX);
        $user = "PROFIL PELAMAR:\n{$digest}\n\nIKLAN ({$this->label($v)}):\n{$adText}";

        try {
            $reply = $this->chat->json($settings->analysisModel, self::SYSTEM, $user, AnalysisSchema::NAME, AnalysisSchema::schema());
        } catch (AiStopException $e) {
            $this->record($v, $settings, $runId, $e->cost, $e->getMessage());

            throw $e;
        } catch (AiCallException $e) {
            $this->record($v, $settings, $runId, $e->cost, $e->getMessage());

            return $this->store($v, $settings, 'gagal', $e->cost, null, $e->getMessage());
        }

        $this->record($v, $settings, $runId, $reply->cost, null);

        $since = $v->posted_on?->toDateString() ?? $v->created_at->setTimezone('Asia/Jakarta')->toDateString();

        return $this->store($v, $settings, 'ok', $reply->cost, $this->validator->clean($reply->data, $adText, $since), null);
    }

    private function label(Vacancy $v): string
    {
        return trim((string) ($v->company ?? '-')).' · '.trim((string) ($v->position ?? $v->title ?? '-'));
    }

    /** @param ?array<string, mixed> $result */
    private function store(Vacancy $v, AiSettings $settings, string $status, float $cost, ?array $result, ?string $error): VacancyAnalysis
    {
        return VacancyAnalysis::updateOrCreate(['vacancy_id' => $v->id], [
            'status' => $status,
            'model' => mb_substr($settings->analysisModel, 0, 100),
            'cost' => $cost,
            'result' => $result,
            'error' => $error === null ? null : mb_substr($error, 0, 255),
        ]);
    }

    private function record(Vacancy $v, AiSettings $settings, ?int $runId, float $cost, ?string $error): void
    {
        AiCall::create([
            'vacancy_run_id' => $runId,
            'query' => mb_substr("#{$v->id} {$this->label($v)}", 0, 255),
            'engine' => AiCall::ANALYSIS_ENGINE,
            'model' => mb_substr($settings->analysisModel, 0, 100),
            'cost' => $cost,
            'searches' => 0,
            'results' => 0,
            'status' => $error === null ? 'ok' : 'gagal',
            'error' => $error === null ? null : mb_substr($error, 0, 255),
        ]);
    }
}
