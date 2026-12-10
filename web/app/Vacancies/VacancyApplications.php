<?php

namespace App\Vacancies;

use App\Applications\ApplicationStatus;
use App\Models\Application;
use App\Models\Vacancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Tombol "✓ Dilamar" di baris lowongan: memakai lamaran yang sudah ada bila ada, dan tidak pernah memundurkan status. */
final class VacancyApplications
{
    public function markApplied(Vacancy $v, CarbonImmutable $today): Application
    {
        $company = trim((string) $v->company);
        $position = trim((string) $v->position);
        if ($company === '' || $position === '') {
            throw new InvalidArgumentException('Perusahaan atau posisi belum terbaca.');
        }

        return DB::transaction(function () use ($v, $company, $position, $today): Application {
            $open = array_map(
                fn (ApplicationStatus $status) => $status->value,
                array_filter(ApplicationStatus::cases(), fn (ApplicationStatus $status) => ! $status->isFinal()),
            );

            $application = Application::where('vacancy_id', $v->id)->whereIn('status', $open)->latest('id')->first()
                ?? Application::where('match_key', Application::matchKey($company, $position))->whereIn('status', $open)->latest('id')->first();

            if ($application === null) {
                $application = Application::open([
                    'company' => $company,
                    'position' => $position,
                    'source' => $v->domain,
                    'job_url' => $v->url,
                    'vacancy_id' => $v->id,
                ], ApplicationStatus::Prepared, $today);
            } elseif ($application->vacancy_id === null) {
                $application->vacancy_id = $v->id;
                $application->job_url ??= $v->url;
                $application->save();
            }

            if ($application->status === ApplicationStatus::Prepared) {
                $application->changeStatus(ApplicationStatus::Applied, $today);
            }

            return $application->refresh();
        });
    }
}
