<?php

namespace App\Http\Controllers;

use App\Applications\ApplicationStatus;
use App\CoverLetter\CoverLetterPdf;
use App\Http\Requests\ApplicationStatusRequest;
use App\Http\Requests\ApplicationStoreRequest;
use App\Http\Requests\ApplicationUpdateRequest;
use App\Models\Application;
use App\Models\ApplicationEvent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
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
                'has_letter' => $application->letter_text !== null || $application->plain_letter_text !== null,
                'has_pdf' => $application->letter_text !== null,
                'job_url' => $application->job_url,
            ]);

        return Inertia::render('Applications/Index', [
            'applications' => $applications,
            'counts' => $counts,
            'filters' => ['status' => $status?->value, 'q' => $q],
            'statuses' => ApplicationStatus::options(),
            'today' => $this->today()->toDateString(),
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

    public function show(Application $application): Response
    {
        $timezone = config('lamaran.timezone');

        return Inertia::render('Applications/Show', [
            'application' => [
                'id' => $application->id,
                'company' => $application->company,
                'position' => $application->position,
                'status' => $application->status->value,
                'status_label' => $application->status->label(),
                'source' => $application->source,
                'job_url' => $application->job_url,
                'applied_on' => $application->applied_on?->toDateString(),
                'notes' => $application->notes,
                'form_answers' => $application->form_answers,
                'events' => $application->events->map(fn (ApplicationEvent $event) => [
                    'id' => $event->id,
                    'status' => $event->status->value,
                    'status_label' => $event->status->label(),
                    'happened_on' => $event->happened_on->toDateString(),
                    'note' => $event->note,
                ])->all(),
                'letter' => $application->letter_text === null ? null : [
                    'format' => $application->letter_format,
                    'filename' => $application->letter_filename,
                    'saved_on' => $application->letter_saved_at?->setTimezone($timezone)->toDateString(),
                ],
                'plain_letter' => $application->plain_letter_text === null ? null : [
                    'format' => $application->plain_letter_format,
                    'text' => $application->plain_letter_text,
                    'saved_on' => $application->plain_letter_saved_at?->setTimezone($timezone)->toDateString(),
                ],
            ],
            'statuses' => ApplicationStatus::options(),
            'today' => $this->today()->toDateString(),
        ]);
    }

    public function update(ApplicationUpdateRequest $request, Application $application): RedirectResponse
    {
        $application->fill([
            ...$request->safe()->only(['company', 'position', 'source', 'job_url', 'applied_on', 'notes']),
            'form_answers' => $request->formAnswers(),
        ])->save();

        return redirect("/lamaran/{$application->id}")->with('flash.success', 'Lamaran disimpan.');
    }

    public function changeStatus(ApplicationStatusRequest $request, Application $application): RedirectResponse
    {
        $application->changeStatus(
            $request->enum('status', ApplicationStatus::class),
            CarbonImmutable::parse($request->validated('happened_on')),
            $request->validated('note'),
        );

        // Aksi cepat "✓ Dilamar" dari daftar Lamaran kembali ke daftar (beserta filternya); dari tempat lain ke detail.
        $referer = (string) $request->headers->get('referer');
        $refererHost = parse_url($referer, PHP_URL_HOST);
        $fromList = ($refererHost === null || $refererHost === $request->getHost()) && parse_url($referer, PHP_URL_PATH) === '/lamaran';

        return redirect($fromList ? $referer : "/lamaran/{$application->id}")->with('flash.success', 'Status diperbarui.');
    }

    /** Surat yang dikirim, dibuat ulang menjadi PDF dari teks finalnya. */
    public function letter(Application $application, CoverLetterPdf $pdf): HttpResponse
    {
        abort_if($application->letter_text === null, 404);

        $filename = $application->letter_filename ?? 'Surat_Lamaran.pdf';

        return response($pdf->render($application->letter_text)['bytes'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function destroyEvent(Application $application, ApplicationEvent $event): RedirectResponse
    {
        if (! $application->removeEvent($event)) {
            return redirect("/lamaran/{$application->id}")
                ->with('flash.error', 'Baris riwayat terakhir tidak bisa dihapus. Hapus lamarannya kalau memang salah catat.');
        }

        return redirect("/lamaran/{$application->id}")->with('flash.success', 'Baris riwayat dihapus.');
    }

    public function destroy(Application $application): RedirectResponse
    {
        $application->delete();

        return redirect('/lamaran')->with('flash.success', 'Lamaran dihapus.');
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now(config('lamaran.timezone'));
    }
}
