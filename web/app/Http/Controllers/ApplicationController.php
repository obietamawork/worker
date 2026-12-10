<?php

namespace App\Http\Controllers;

use App\Applications\ApplicationStatus;
use App\Http\Requests\ApplicationStoreRequest;
use App\Models\Application;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ApplicationController extends Controller
{
    public function index(Request $request): Response
    {
        $status = is_string($value = $request->query('status')) ? ApplicationStatus::tryFrom($value) : null;
        $q = is_string($value = $request->query('q')) && trim($value) !== '' ? trim($value) : null;

        // Jumlah per status mengikuti kata kunci pencarian, tapi tidak mengikuti tab status yang dipilih.
        $search = Application::query()->when($q, fn (Builder $query) => $query->where(
            fn (Builder $where) => $where->where('company', 'like', "%{$q}%")->orWhere('position', 'like', "%{$q}%"),
        ));

        $byStatus = (clone $search)->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $counts = ['semua' => (int) $byStatus->sum()];
        foreach (ApplicationStatus::cases() as $case) {
            $counts[$case->value] = (int) ($byStatus[$case->value] ?? 0);
        }

        $applications = $search
            ->when($status, fn (Builder $query) => $query->where('status', $status->value))
            ->latest('updated_at')
            ->latest('id')
            ->get()
            ->map(fn (Application $application) => [
                'id' => $application->id,
                'company' => $application->company,
                'position' => $application->position,
                'status' => $application->status->value,
                'status_label' => $application->status->label(),
                'applied_on' => $application->applied_on?->toDateString(),
                'updated_on' => $application->updated_at->setTimezone(config('lamaran.timezone'))->toDateString(),
                'has_letter' => $application->letter_text !== null,
            ]);

        return Inertia::render('Applications/Index', [
            'applications' => $applications,
            'counts' => $counts,
            'filters' => ['status' => $status?->value, 'q' => $q],
            'statuses' => ApplicationStatus::options(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Applications/Create', [
            'statuses' => ApplicationStatus::options(),
            'today' => $this->today()->toDateString(),
        ]);
    }

    public function store(ApplicationStoreRequest $request): RedirectResponse
    {
        $application = Application::open(
            $request->safe()->only(['company', 'position', 'source', 'job_url', 'notes']),
            $request->enum('status', ApplicationStatus::class),
            CarbonImmutable::parse($request->validated('happened_on')),
        );

        return redirect("/lamaran/{$application->id}")->with('flash.success', 'Lamaran dicatat.');
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now(config('lamaran.timezone'));
    }
}
