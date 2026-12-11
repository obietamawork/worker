<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Lowongan yang ditemukan dari halaman pantauan atau pencarian AI. Tidak pernah dihapus, hanya disembunyikan.
 *
 * @property int $id
 * @property string $url
 * @property string $domain
 * @property string $source 'pantauan' atau 'ai'
 * @property ?int $watched_page_id
 * @property ?string $company
 * @property ?string $position
 * @property ?string $title
 * @property ?string $location
 * @property ?string $employment_type
 * @property ?string $salary
 * @property ?CarbonImmutable $deadline
 * @property ?CarbonImmutable $posted_on
 * @property ?string $ad_text
 * @property ?string $snippet
 * @property ?array<string, mixed> $facts
 * @property string $read_status 'ok' atau 'gagal'
 * @property ?string $read_error
 * @property ?string $hidden_reason
 * @property ?CarbonImmutable $hidden_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read ?Application $application
 * @property-read ?WatchedPage $watchedPage
 * @property-read ?VacancyAnalysis $analysis
 */
class Vacancy extends Model
{
    protected $fillable = [
        'url', 'domain', 'source', 'watched_page_id', 'company', 'position', 'title', 'location',
        'employment_type', 'salary', 'deadline', 'posted_on', 'ad_text', 'snippet', 'facts',
        'read_status', 'read_error', 'hidden_reason', 'hidden_at',
    ];

    protected function casts(): array
    {
        return [
            'deadline' => 'immutable_date',
            'posted_on' => 'immutable_date',
            'facts' => 'array',
            'hidden_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * IPK minimal 3.0 harus kembali sebagai float, bukan 3: tanpa flag ini JSON menyimpannya sebagai bilangan bulat.
     *
     * @param  mixed  $value
     * @param  int  $flags
     */
    protected function asJson($value, $flags = 0)
    {
        return parent::asJson($value, $flags | JSON_PRESERVE_ZERO_FRACTION);
    }

    /** @return HasOne<Application, $this> */
    public function application(): HasOne
    {
        return $this->hasOne(Application::class)->latestOfMany('id');
    }

    /** @return HasOne<VacancyAnalysis, $this> */
    public function analysis(): HasOne
    {
        return $this->hasOne(VacancyAnalysis::class);
    }

    /** @return BelongsTo<WatchedPage, $this> */
    public function watchedPage(): BelongsTo
    {
        return $this->belongsTo(WatchedPage::class);
    }
}
