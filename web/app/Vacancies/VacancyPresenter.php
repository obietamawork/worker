<?php

namespace App\Vacancies;

use App\Models\Vacancy;
use App\Vacancies\Checking\OwnerFacts;
use App\Vacancies\Checking\RequirementChecker;
use Carbon\CarbonImmutable;

/** Bentuk satu lowongan untuk halaman Lowongan, beserta hasil cek syarat dan tab tempatnya. */
final class VacancyPresenter
{
    public const DEADLINE_PASSED = 'Batas waktu lewat';

    public function __construct(private RequirementChecker $checker) {}

    /** @return array<string, mixed> */
    public function row(Vacancy $v, ?OwnerFacts $owner, CarbonImmutable $today): array
    {
        $facts = is_array($v->facts) ? $v->facts : [];
        $checks = $owner === null ? [] : $this->checker->check($facts, $owner, $today);
        $deadline = $v->deadline?->startOfDay();
        $application = $v->application;

        return [
            'id' => $v->id,
            'url' => $v->url,
            'domain' => $v->domain,
            'source' => $v->source,
            'company' => $v->company,
            'position' => $v->position,
            'title' => $v->title,
            'location' => $v->location,
            'salary' => $v->salary,
            'deadline' => $deadline?->toDateString(),
            'days_left' => $deadline === null ? null : (int) round($today->startOfDay()->diffInDays($deadline, false)),
            'read_status' => $v->read_status,
            'read_error' => $v->read_error,
            'checks' => $checks,
            'failed' => $this->checker->failed($checks),
            'bond' => $facts['bond'] ?? null,
            'diploma_hold' => $facts['diploma_hold'] ?? null,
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
        return $this->row($v, $owner, $today) + [
            'ad_text' => $v->ad_text,
            'snippet' => $v->snippet,
            'facts' => $v->facts,
            'employment_type' => $v->employment_type,
            'posted_on' => $v->posted_on?->toDateString(),
            'created_at' => $v->created_at?->toIso8601String(),
        ];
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
}
