<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hasil analisis AI satu lowongan (rancangan Plan 5): fakta pengisi celah, putusan jurusan, tanda penipuan,
 * skor, dan kalimat perusahaan. `result` sudah divalidasi AnalysisValidator; null bila analisis gagal.
 *
 * @property int $id
 * @property int $vacancy_id
 * @property string $status 'ok' atau 'gagal'
 * @property string $model
 * @property float $cost
 * @property ?array<string, mixed> $result
 * @property ?string $error
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class VacancyAnalysis extends Model
{
    protected $fillable = ['vacancy_id', 'status', 'model', 'cost', 'result', 'error'];

    protected function casts(): array
    {
        return [
            'cost' => 'float',
            'result' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * IPK minimal 3.0 harus kembali sebagai float, seperti Vacancy::asJson.
     *
     * @param  mixed  $value
     * @param  int  $flags
     */
    protected function asJson($value, $flags = 0)
    {
        return parent::asJson($value, $flags | JSON_PRESERVE_ZERO_FRACTION);
    }

    /** @return BelongsTo<Vacancy, $this> */
    public function vacancy(): BelongsTo
    {
        return $this->belongsTo(Vacancy::class);
    }
}
