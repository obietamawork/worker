<?php

namespace App\Models;

use App\Applications\ApplicationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu perubahan status lamaran, dengan tanggal kejadiannya (boleh di masa depan, mis. jadwal wawancara).
 *
 * @property int $id
 * @property int $application_id
 * @property ApplicationStatus $status
 * @property CarbonImmutable $happened_on
 * @property ?string $note
 */
class ApplicationEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['status', 'happened_on', 'note'];

    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'happened_on' => 'immutable_date',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }
}
