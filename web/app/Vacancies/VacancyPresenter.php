<?php

namespace App\Vacancies;

use App\Models\Vacancy;
use App\Models\VacancyAnalysis;
use App\Vacancies\Checking\OwnerFacts;
use App\Vacancies\Checking\RequirementChecker;
use App\Vacancies\Checking\ScamRules;
use Carbon\CarbonImmutable;

/**
 * Bentuk satu lowongan untuk halaman Lowongan, beserta hasil cek syarat dan tab tempatnya.
 * Hasil analisis AI (Plan 5) hanya mengisi nilai yang kosong dari aturan; nilai itu dicatat di ai_fields.
 */
final class VacancyPresenter
{
    public const DEADLINE_PASSED = 'Batas waktu lewat';

    /** Fakta syarat yang boleh diisi AI bila aturan tidak menemukannya. */
    private const AI_FACTS = ['ipk_min', 'age_max', 'experience_min', 'grad_years'];

    public function __construct(
        private RequirementChecker $checker,
        private ScamRules $scamRules,
    ) {}

    /** @return array<string, mixed> */
    public function row(Vacancy $v, ?OwnerFacts $owner, CarbonImmutable $today): array
    {
        $effective = $this->effective($v);
        $facts = $effective['facts'];
        $ai = $effective['ai'];
        $checks = $owner === null ? [] : $this->checker->check($facts, $owner, $today);
        $deadline = $effective['deadline'];
        $application = $v->application;
        $analysis = $v->analysis;

        return [
            'id' => $v->id,
            'url' => $v->url,
            'domain' => $v->domain,
            'source' => $v->source,
            'company' => $v->company,
            'position' => $v->position,
            'title' => $v->title,
            'location' => $effective['location'],
            'salary' => $effective['salary'],
            'deadline' => $deadline?->toDateString(),
            'days_left' => $deadline === null ? null : (int) round($today->startOfDay()->diffInDays($deadline, false)),
            'read_status' => $v->read_status,
            'read_error' => $v->read_error,
            'checks' => $checks,
            'failed' => $this->checker->failed($checks),
            'bond' => $facts['bond'] ?? null,
            'diploma_hold' => $facts['diploma_hold'] ?? null,
            'scam' => $this->scam($v, $ai),
            'score' => $ai !== null && is_int($ai['score'] ?? null) ? ['role' => (string) ($ai['role'] ?? 'Lainnya'), 'score' => $ai['score']] : null,
            'ai_fields' => $effective['ai_fields'],
            'analysis' => $analysis === null ? null : ['status' => $analysis->status, 'error' => $analysis->error],
            'hidden_reason' => $v->hidden_reason ?? ($deadline !== null && $deadline->lessThan($today->startOfDay()) ? self::DEADLINE_PASSED : null),
            'application' => $application === null ? null : [
                'id' => $application->id,
                'status' => $application->status->value,
                'status_label' => $application->status->label(),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function detail(Vacancy $v, ?OwnerFacts $owner, CarbonImmutable $today): array
    {
        return array_replace($this->row($v, $owner, $today), [
            'ad_text' => $v->ad_text,
            'snippet' => $v->snippet,
            'facts' => $this->effective($v)['facts'],
            'employment_type' => $v->employment_type,
            'posted_on' => $v->posted_on?->toDateString(),
            'created_at' => $v->created_at?->toIso8601String(),
            'analysis' => $this->analysisDetail($v->analysis),
        ]);
    }

    /** @param array<string, mixed> $row */
    public function tab(array $row): string
    {
        return match (true) {
            $row['hidden_reason'] !== null => 'sembunyi',
            $row['failed'] => 'tidak',
            default => 'layak',
        };
    }

    /**
     * Nilai aturan dulu; nilai AI hanya untuk yang kosong.
     *
     * @return array{location: ?string, salary: ?string, deadline: ?CarbonImmutable, facts: array<string, mixed>, ai_fields: list<string>, ai: ?array<string, mixed>}
     */
    private function effective(Vacancy $v): array
    {
        $analysis = $v->analysis;
        $ai = $analysis?->status === 'ok' && is_array($analysis->result) ? $analysis->result : null;
        $facts = is_array($v->facts) ? $v->facts : [];
        $aiFields = [];

        $location = $v->location;
        if (($location === null || trim($location) === '') && is_string($ai['location'] ?? null)) {
            [$location, $aiFields[]] = [$ai['location'], 'location'];
        }

        $salary = $v->salary;
        if (($salary === null || trim($salary) === '') && is_string($ai['salary'] ?? null)) {
            [$salary, $aiFields[]] = [$ai['salary'], 'salary'];
        }

        $deadline = $v->deadline?->startOfDay();
        if ($deadline === null && is_string($ai['deadline'] ?? null)) {
            [$deadline, $aiFields[]] = [CarbonImmutable::parse($ai['deadline'])->startOfDay(), 'deadline'];
        }

        foreach (self::AI_FACTS as $key) {
            if (($facts[$key] ?? null) === null && ($ai[$key] ?? null) !== null) {
                [$facts[$key], $aiFields[]] = [$ai[$key], $key];
            }
        }
        if (is_array($ai['major'] ?? null)) {
            $facts['major_ai'] = $ai['major'];
        }

        return ['location' => $location, 'salary' => $salary, 'deadline' => $deadline, 'facts' => $facts, 'ai_fields' => $aiFields, 'ai' => $ai];
    }

    /**
     * Tanda penipuan dari aturan gratis, lalu dari AI.
     *
     * @param  ?array<string, mixed>  $ai
     * @return list<array{flag: string, quote: string, source: string}>
     */
    private function scam(Vacancy $v, ?array $ai): array
    {
        $flags = [];
        $ruleQuotes = [];
        foreach ($this->scamRules->flags($v->ad_text) as $flag) {
            $flags[] = $flag + ['source' => 'aturan'];
            $ruleQuotes[] = $this->quoteKey($flag['quote']);
        }
        foreach (is_array($ai['scam'] ?? null) ? $ai['scam'] : [] as $flag) {
            // Kalimat yang sudah ditandai aturan tidak ditampilkan dua kali.
            if (is_string($flag['flag'] ?? null) && is_string($flag['quote'] ?? null)
                && ! in_array($this->quoteKey($flag['quote']), $ruleQuotes, true) && ! $this->scamRules->isDenial($flag['quote'])) {
                $flags[] = ['flag' => $flag['flag'], 'quote' => $flag['quote'], 'source' => 'ai'];
            }
        }

        return $flags;
    }

    private function quoteKey(string $quote): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $quote) ?? '', " .,;:\"'“”"));
    }

    /** @return ?array<string, mixed> */
    private function analysisDetail(?VacancyAnalysis $analysis): ?array
    {
        if ($analysis === null) {
            return null;
        }

        $result = is_array($analysis->result) ? $analysis->result : [];

        return [
            'status' => $analysis->status,
            'error' => $analysis->error,
            'model' => $analysis->model,
            'cost' => $analysis->cost,
            'created_at' => $analysis->updated_at?->setTimezone('Asia/Jakarta')->toDateString(),
            'score_reason' => $result['score_reason'] ?? null,
            'company_fact' => $result['company_fact'] ?? null,
            'sentence_id' => $result['sentence_id'] ?? null,
            'sentence_en' => $result['sentence_en'] ?? null,
            'major_reason' => $result['major']['reason'] ?? null,
        ];
    }
}
