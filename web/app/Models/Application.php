<?php

namespace App\Models;

use App\Applications\ApplicationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Satu lamaran. Status hanya berubah lewat open() dan changeStatus(), supaya setiap
 * perubahan tercatat di riwayat dan tanggal dilamar terisi sekali saja.
 *
 * @property int $id
 * @property string $company
 * @property string $position
 * @property string $match_key
 * @property ApplicationStatus $status
 * @property ?string $source
 * @property ?string $job_url
 * @property ?CarbonImmutable $applied_on
 * @property ?string $notes
 * @property list<array{question: string, answer: string}> $form_answers
 * @property ?string $letter_format
 * @property ?string $letter_filename
 * @property ?string $letter_text
 * @property ?CarbonImmutable $letter_saved_at
 * @property ?string $plain_letter_format
 * @property ?string $plain_letter_text
 * @property ?CarbonImmutable $plain_letter_saved_at
 * @property ?int $vacancy_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Collection<int, ApplicationEvent> $events
 * @property-read ?Vacancy $vacancy
 */
class Application extends Model
{
    protected $fillable = [
        'company', 'position', 'source', 'job_url', 'applied_on', 'notes', 'form_answers',
        'letter_format', 'letter_filename', 'letter_text', 'letter_saved_at',
        'plain_letter_format', 'plain_letter_text', 'plain_letter_saved_at',
        'vacancy_id',
    ];

    protected $attributes = ['form_answers' => '[]'];

    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'applied_on' => 'immutable_date',
            'form_answers' => 'array',
            'letter_saved_at' => 'immutable_datetime',
            'plain_letter_saved_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Application $application) {
            $application->match_key = static::matchKey($application->company, $application->position);
        });
    }

    /** Kunci untuk mengenali perusahaan + posisi yang sama: huruf kecil, spasi beruntun jadi satu. */
    public static function matchKey(string $company, string $position): string
    {
        $normalize = fn (string $text) => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $text)));

        return $normalize($company).'|'.$normalize($position);
    }

    public static function open(array $attributes, ApplicationStatus $status, CarbonImmutable $on, ?string $note = null): self
    {
        return DB::transaction(function () use ($attributes, $status, $on, $note) {
            $application = new self($attributes);
            $application->recordStatus($status, $on, $note);

            return $application;
        });
    }

    public function changeStatus(ApplicationStatus $status, CarbonImmutable $on, ?string $note = null): ApplicationEvent
    {
        return DB::transaction(fn () => $this->recordStatus($status, $on, $note));
    }

    /**
     * Menghapus baris riwayat yang salah catat. Status kembali ke baris yang terakhir dicatat.
     * Baris terakhir yang tersisa tidak bisa dihapus: hapus lamarannya kalau memang salah.
     */
    public function removeEvent(ApplicationEvent $event): bool
    {
        return DB::transaction(function () use ($event) {
            if ($this->events()->count() <= 1) {
                return false;
            }

            $event->delete();
            $this->status = $this->events()->reorder()->latest('id')->firstOrFail()->status;
            $this->save();

            return true;
        });
    }

    /** @return HasMany<ApplicationEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ApplicationEvent::class)->orderBy('happened_on')->orderBy('id');
    }

    /** @return BelongsTo<Vacancy, $this> */
    public function vacancy(): BelongsTo
    {
        return $this->belongsTo(Vacancy::class);
    }

    private function recordStatus(ApplicationStatus $status, CarbonImmutable $on, ?string $note): ApplicationEvent
    {
        $day = $on->startOfDay();

        $this->status = $status;
        if ($status === ApplicationStatus::Applied && $this->applied_on === null) {
            $this->applied_on = $day;
        }
        $this->save();

        return $this->events()->create(['status' => $status, 'happened_on' => $day, 'note' => $note]);
    }
}
