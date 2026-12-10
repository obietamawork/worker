<?php

namespace App\Models;

use App\Profile\Profile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Hasil impor dokumen profil. Setiap impor menambah satu baris; yang dipakai selalu yang terbaru.
 *
 * @property array $data
 * @property CarbonImmutable $imported_at
 * @property ?array<string, int> $cv_pages Jumlah halaman CV/Resume per kombinasi; null kalau belum dihitung.
 */
class ProfileSnapshot extends Model
{
    public $timestamps = false;

    protected $fillable = ['data', 'imported_at', 'cv_pages'];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'imported_at' => 'immutable_datetime',
            'cv_pages' => 'array',
        ];
    }

    public static function current(): ?Profile
    {
        $latest = static::query()->latest('id')->first();

        return $latest === null ? null : Profile::fromArray($latest->data);
    }

    /** @return ?array<string, int> Jumlah halaman CV/Resume dari snapshot terbaru, atau null. */
    public static function currentCvPages(): ?array
    {
        return static::query()->latest('id')->first()?->cv_pages;
    }

    /**
     * Data kartu "Dokumen lamaran" di Beranda: null kalau snapshot terbaru belum memuat CV.
     *
     * @return ?array{pages: ?array<string, int>}
     */
    public static function cvSummary(): ?array
    {
        $latest = static::query()->latest('id')->first();

        if ($latest === null || ! Profile::fromArray($latest->data)->hasCv()) {
            return null;
        }

        return ['pages' => $latest->cv_pages];
    }

    public static function latestImportedAt(): ?CarbonImmutable
    {
        return static::query()->latest('id')->first()?->imported_at;
    }

    /** Waktu impor terakhir untuk ditampilkan, misalnya "10 Desember 2026 pukul 03.50", atau null. */
    public static function latestImportedAtLabel(): ?string
    {
        return static::latestImportedAt()
            ?->setTimezone(config('lamaran.timezone'))
            ->locale('id')
            ->translatedFormat('j F Y \p\u\k\u\l H.i');
    }
}
