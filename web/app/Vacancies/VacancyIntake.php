<?php

namespace App\Vacancies;

use App\Models\Vacancy;
use App\Models\WatchedPage;
use App\Vacancies\Fetch\DomainBlocklist;
use App\Vacancies\Fetch\PageFetcher;
use App\Vacancies\Fetch\UrlNormalizer;
use App\Vacancies\Reading\PageReader;
use App\Vacancies\Reading\VacancyFacts;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Pintu masuk satu URL lowongan (rancangan Plan 4 5.6): URL yang pernah dilihat tidak pernah diambil
 * atau diproses lagi, domain terblokir dan halaman daftar dilewati, lowongan yang sama di URL lain dicatat duplikat.
 */
final class VacancyIntake
{
    public function __construct(
        private PageFetcher $fetcher,
        private PageReader $reader,
        private VacancyFacts $facts,
    ) {}

    /** @param list<string> $blockedDomains */
    public function take(string $url, string $source, array $blockedDomains, ?string $title = null, ?string $snippet = null, ?WatchedPage $page = null): IntakeOutcome
    {
        $url = UrlNormalizer::normalize($url);
        if ($url === null) {
            return IntakeOutcome::Skipped;
        }

        if ($this->known($url)) {
            return IntakeOutcome::Known;
        }

        if (DomainBlocklist::blocks($url, $blockedDomains)) {
            return $this->skip($url, 'diblokir');
        }

        if (UrlNormalizer::looksLikeListing($url)) {
            return $this->skip($url, 'bukan halaman lowongan');
        }

        $title = $this->limit($title);
        $base = [
            'url' => $url,
            'domain' => $this->domain($url),
            'source' => $source,
            'watched_page_id' => $page?->id,
            'title' => $title,
            'snippet' => $snippet !== null && trim($snippet) !== '' ? trim($snippet) : null,
        ];

        $fetched = $this->fetcher->fetch($url, $blockedDomains);
        if (! $fetched->ok()) {
            return $this->store($base + [
                'position' => $title,
                'read_status' => 'gagal',
                'read_error' => $fetched->message,
            ], IntakeOutcome::Failed);
        }

        $read = $this->reader->read((string) $fetched->html, $title);
        $facts = $this->facts->extract($read->adText);

        $company = $read->company;
        // Tanpa data terstruktur, perusahaan hanya ditebak dari nama situs; nama yang diisi pemilik di pantauan lebih tepat untuk surat.
        if (! $read->structured && $page !== null && trim((string) $page->company) !== '') {
            $company = trim((string) $page->company);
        }

        $duplicate = $this->duplicateOf($company, $read->position, $read->company);
        if ($duplicate !== null) {
            return $this->skip($url, 'duplikat dari #'.$duplicate->id);
        }

        return $this->store($base + [
            'company' => $this->limit($company),
            'position' => $this->limit($read->position),
            'location' => $this->limit($read->location),
            'employment_type' => $this->limit($read->employmentType),
            'salary' => $this->limit($read->salary ?? $facts['salary']),
            'deadline' => $read->deadline ?? ($facts['deadline'] !== null ? CarbonImmutable::parse($facts['deadline']) : null),
            'posted_on' => $read->postedOn,
            'ad_text' => $read->adText,
            'facts' => $facts,
            'read_status' => 'ok',
        ], IntakeOutcome::New);
    }

    private function known(string $url): bool
    {
        return Vacancy::where('url', $url)->exists() || DB::table('skipped_urls')->where('url', $url)->exists();
    }

    private function skip(string $url, string $reason): IntakeOutcome
    {
        DB::table('skipped_urls')->insertOrIgnore(['url' => $url, 'reason' => $reason, 'created_at' => now(), 'updated_at' => now()]);

        return IntakeOutcome::Skipped;
    }

    /** @param array<string, mixed> $attributes */
    private function store(array $attributes, IntakeOutcome $outcome): IntakeOutcome
    {
        try {
            Vacancy::create($attributes);
        } catch (UniqueConstraintViolationException) {
            return IntakeOutcome::Known;
        }

        return $outcome;
    }

    private function duplicateOf(?string $company, ?string $position, ?string $siteName): ?Vacancy
    {
        $company = $company !== null ? mb_strtolower(trim($company)) : '';
        $position = $position !== null ? mb_strtolower(trim($position)) : '';
        $siteName = $siteName !== null ? mb_strtolower(trim($siteName)) : '';
        // Posisi yang sama dengan nama perusahaan atau nama situs hanyalah judul situs: tidak membedakan lowongan.
        if ($company === '' || $position === '' || $position === $company || $position === $siteName) {
            return null;
        }

        // Lowongan yang batas waktunya lewat sudah tersembunyi otomatis (VacancyPresenter); posting ulangnya harus masuk lagi.
        $today = CarbonImmutable::now('Asia/Jakarta')->startOfDay()->toDateString();

        return Vacancy::query()
            ->whereNull('hidden_at')
            ->where(fn ($q) => $q->whereNull('deadline')->orWhereDate('deadline', '>=', $today))
            ->whereRaw('lower(trim(company)) = ?', [$company])
            ->whereNotNull('position')
            ->orderBy('id')
            ->get(['id', 'company', 'position'])
            ->first(fn (Vacancy $v) => mb_strtolower(trim((string) $v->position)) === $position);
    }

    private function domain(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }

    private function limit(?string $value): ?string
    {
        return $value === null ? null : mb_substr($value, 0, 255);
    }
}
