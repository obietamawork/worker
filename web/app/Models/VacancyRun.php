<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu proses latar belakang: cek perusahaan pantauan ('pantauan') atau cari dengan AI ('ai').
 *
 * @property int $id
 * @property string $kind
 * @property string $status 'queued', 'running', 'done', atau 'failed'
 * @property ?array<string, mixed> $summary
 * @property ?string $message
 * @property ?CarbonImmutable $started_at
 * @property ?CarbonImmutable $finished_at
 * @property CarbonImmutable $created_at
 */
class VacancyRun extends Model
{
    protected $fillable = ['kind', 'status', 'summary', 'message', 'started_at', 'finished_at'];

    protected function casts(): array
    {
        return [
            'summary' => 'array',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
