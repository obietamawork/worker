<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu panggilan pencarian ke OpenRouter beserta biayanya (rancangan Plan 4 5.6).
 *
 * @property int $id
 * @property ?int $vacancy_run_id
 * @property string $query
 * @property string $engine
 * @property string $model
 * @property float $cost
 * @property int $searches
 * @property int $results
 * @property string $status 'ok' atau 'gagal'
 * @property ?string $error
 */
class AiCall extends Model
{
    /** Nilai `engine` untuk panggilan analisis lowongan (Plan 5); selain itu nama mesin pencari. */
    public const ANALYSIS_ENGINE = 'analisis';

    protected $fillable = ['vacancy_run_id', 'query', 'engine', 'model', 'cost', 'searches', 'results', 'status', 'error'];

    protected function casts(): array
    {
        return [
            'cost' => 'float',
            'searches' => 'integer',
            'results' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
