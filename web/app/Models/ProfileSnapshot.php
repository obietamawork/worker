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
 */
class ProfileSnapshot extends Model
{
    public $timestamps = false;

    protected $fillable = ['data', 'imported_at'];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'imported_at' => 'immutable_datetime',
        ];
    }

    public static function current(): ?Profile
    {
        $latest = static::query()->latest('id')->first();

        return $latest === null ? null : Profile::fromArray($latest->data);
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
