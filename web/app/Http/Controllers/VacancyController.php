<?php

namespace App\Http\Controllers;

use App\Http\Requests\VacancyHideRequest;
use App\Http\Requests\VacancyUpdateRequest;
use App\Models\ProfileSnapshot;
use App\Models\Vacancy;
use App\Models\VacancyRun;
use App\Settings\AiSettings;
use App\Vacancies\Analysis\AnalysisRunner;
use App\Vacancies\Analysis\ProfileDigest;
use App\Vacancies\Checking\OwnerFacts;
use App\Vacancies\RunStarter;
use App\Vacancies\Searching\CostSummary;
use App\Vacancies\VacancyPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class VacancyController extends Controller
{
    private const TABS = ['layak', 'tidak', 'sembunyi'];

    /** Proses yang masih antre lebih lama dari ini berarti worker kemungkinan tidak berjalan. */
    private const STUCK_SECONDS = 60;

    public function __construct(private VacancyPresenter $presenter) {}

    public function index(Request $request, CostSummary $costs): Response
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'layak';
        [$owner, $today] = [$this->owner(), $this->today()];

        $counts = array_fill_keys(self::TABS, 0);
        $rows = [];
        // Urutan akhir memakai batas waktu efektif (kolom ?? hasil AI), jadi diurutkan lagi di bawah.
        $vacancies = Vacancy::with(['application', 'analysis'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        foreach ($vacancies as $vacancy) {
            $row = $this->presenter->row($vacancy, $owner, $today);
            $rowTab = $this->presenter->tab($row);
            $counts[$rowTab]++;
            if ($rowTab === $tab) {
                $rows[] = $row;
            }
        }

        // usort stabil (PHP 8): yang batas waktunya sama tetap urut terbaru dulu.
        usort($rows, fn (array $a, array $b) => [$a['deadline'] === null, $a['deadline']] <=> [$b['deadline'] === null, $b['deadline']]);

        $ai = AiSettings::load();

        return Inertia::render('Vacancies/Index', [
            'tab' => $tab,
            'vacancies' => $rows,
            'counts' => $counts,
            'profileReady' => $owner !== null,
            'runs' => ['pantauan' => $this->latestRun('pantauan'), 'ai' => $this->latestRun('ai'), 'analisis' => $this->latestRun('analisis')],
            'ai' => [
                'enabled' => $ai->enabled,
                'key_present' => AiSettings::keyPresent(),
                'estimate' => '±US$'.$this->usd($ai->pricePerSearch() * $ai->perRun),
            ],
            'cost' => ['today' => $costs->today(), 'month' => $costs->month()],
            'analysis' => $this->pendingAnalysis($ai, $costs),
        ]);
    }

    public function show(Vacancy $vacancy): Response
    {
        $vacancy->load(['application', 'analysis']);
        $ai = AiSettings::load();
        $active = VacancyRun::where('kind', 'analisis')
            ->whereIn('status', ['queued', 'running'])
            ->where('created_at', '>=', now()->subMinutes(RunStarter::STALE_MINUTES))
            ->latest('id')
            ->first();
        $target = is_array($active?->summary) ? ($active->summary['vacancy_id'] ?? null) : null;

        return Inertia::render('Vacancies/Show', [
            'vacancy' => $this->presenter->detail($vacancy, $this->owner(), $this->today()),
            // Proses analisis yang masih berjalan (bukan yang macet) untuk lowongan ini: proses satu lowongan untuk
            // lowongan ini, atau proses massal selama lowongan ini masih menunggu giliran. Halaman memantau sampai selesai.
            'analysing' => $active !== null
                && ($target === null ? AnalysisRunner::eligible()->whereKey($vacancy->id)->exists() : $target === $vacancy->id),
            'ai' => ['enabled' => $ai->enabled, 'key_present' => AiSettings::keyPresent()],
            // Pesan proses analisis terakhir untuk lowongan ini, supaya proses yang terhenti tidak berakhir diam-diam.
            'analysis_run' => VacancyRun::where('kind', 'analisis')
                ->whereNotIn('status', ['queued', 'running'])
                ->where('summary->vacancy_id', $vacancy->id)
                ->latest('id')
                ->first(['status', 'message'])
                ?->only(['status', 'message']),
        ]);
    }

    public function update(VacancyUpdateRequest $request, Vacancy $vacancy): RedirectResponse
    {
        $vacancy->update($request->validated());

        return back()->with('flash.success', 'Lowongan diperbarui.');
    }

    public function hide(VacancyHideRequest $request, Vacancy $vacancy): RedirectResponse
    {
        $vacancy->update(['hidden_reason' => $request->validated('reason'), 'hidden_at' => now()]);

        return back()->with('flash.success', 'Lowongan disembunyikan.');
    }

    public function unhide(Vacancy $vacancy): RedirectResponse
    {
        $vacancy->update(['hidden_reason' => null, 'hidden_at' => null]);

        return back()->with('flash.success', 'Lowongan ditampilkan lagi.');
    }

    public function checkWatched(RunStarter $starter): RedirectResponse
    {
        return $starter->start('pantauan') === null
            ? back()->with('flash.error', 'Proses masih berjalan.')
            : back()->with('flash.success', 'Pengecekan dimulai.');
    }

    public function searchAi(RunStarter $starter): RedirectResponse
    {
        if (! AiSettings::load()->enabled) {
            return back()->with('flash.error', 'Mode AI belum dinyalakan di Pengaturan.');
        }
        if (! AiSettings::keyPresent()) {
            return back()->with('flash.error', 'API key OpenRouter belum diisi di web/.env.');
        }

        return $starter->start('ai') === null
            ? back()->with('flash.error', 'Proses masih berjalan.')
            : back()->with('flash.success', 'Pencarian AI dimulai.');
    }

    public function analyze(RunStarter $starter): RedirectResponse
    {
        $blocked = $this->analysisBlocked();
        if ($blocked !== null) {
            return back()->with('flash.error', $blocked);
        }

        return $starter->start('analisis') === null
            ? back()->with('flash.error', 'Proses masih berjalan.')
            : back()->with('flash.success', 'Analisis AI dimulai.');
    }

    public function analyzeOne(Vacancy $vacancy, RunStarter $starter): RedirectResponse
    {
        $blocked = $this->analysisBlocked() ?? (trim((string) $vacancy->ad_text) === '' ? 'Isi iklan belum terbaca, jadi tidak bisa dianalisis.' : null);
        if ($blocked !== null) {
            return back()->with('flash.error', $blocked);
        }

        return $starter->start('analisis', $vacancy->id) === null
            ? back()->with('flash.error', 'Proses masih berjalan.')
            : back()->with('flash.success', 'Analisis AI dimulai.');
    }

    /** Alasan analisis AI belum bisa dijalankan, atau null. Pesannya sama dengan yang dipakai AnalysisRunner. */
    private function analysisBlocked(): ?string
    {
        $ai = AiSettings::load();
        $profile = ProfileSnapshot::current();

        return match (true) {
            ! $ai->enabled => 'Mode AI belum dinyalakan di Pengaturan.',
            ! AiSettings::keyPresent() => 'API key OpenRouter belum diisi di web/.env.',
            $profile === null => 'Impor profil dulu di Pengaturan.',
            app(ProfileDigest::class)->from($profile) === null => 'Profil belum memuat CV atau Bank Jawaban. Jalankan Impor ulang.',
            app(CostSummary::class)->analysesToday() >= $ai->analysisPerDay => "Batas analisis hari ini sudah habis ({$ai->analysisPerDay}).",
            default => null,
        };
    }

    /** @return array{pending: int, estimate: string} jumlah lowongan yang akan dianalisis tombol massal dan perkiraan biayanya */
    private function pendingAnalysis(AiSettings $ai, CostSummary $costs): array
    {
        $pending = min(AnalysisRunner::eligible()->count(), $ai->analysisPerRun, max(0, $ai->analysisPerDay - $costs->analysesToday()));

        return ['pending' => $pending, 'estimate' => '±US$'.$this->usd($pending * AiSettings::ANALYSIS_USD)];
    }

    private function owner(): ?OwnerFacts
    {
        $profile = ProfileSnapshot::current();

        return $profile === null ? null : OwnerFacts::fromProfile($profile);
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Jakarta')->startOfDay();
    }

    /** @return ?array<string, mixed> */
    private function latestRun(string $kind): ?array
    {
        $run = VacancyRun::where('kind', $kind)->latest('id')->first();
        if ($run === null) {
            return null;
        }

        // Proses yang mati di tengah jalan tampil terhenti, supaya tombolnya bisa dipakai lagi (RunStarter menutupnya saat mulai baru).
        if (RunStarter::isStale($run)) {
            return [
                'id' => $run->id,
                'status' => 'failed',
                'message' => RunStarter::STALE_MESSAGE,
                'summary' => $run->summary,
                'created_at' => $run->created_at?->toIso8601String(),
                'finished_at' => null,
                'stuck' => false,
            ];
        }

        // Satu worker mengerjakan satu proses: antre di belakang proses lain yang masih berjalan bukan tanda worker mati.
        $workerBusy = VacancyRun::where('status', 'running')
            ->where('created_at', '>=', now()->subMinutes(RunStarter::STALE_MINUTES))
            ->exists();

        return [
            'id' => $run->id,
            'status' => $run->status,
            'message' => $run->message,
            'summary' => $run->summary,
            'created_at' => $run->created_at?->toIso8601String(),
            'finished_at' => $run->finished_at?->toIso8601String(),
            'stuck' => $run->status === 'queued' && ! $workerBusy
                && $run->created_at !== null && $run->created_at->lt(now()->subSeconds(self::STUCK_SECONDS)),
        ];
    }

    /** Angka dolar dengan koma desimal: 0.01 → "0,01", 0.003 → "0,003". */
    private function usd(float $value): string
    {
        $text = rtrim(rtrim(number_format($value, 4, ',', '.'), '0'), ',');
        [$whole, $decimals] = array_pad(explode(',', $text), 2, '');

        return $whole.','.str_pad($decimals, 2, '0');
    }
}
