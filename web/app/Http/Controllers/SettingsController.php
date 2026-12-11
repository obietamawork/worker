<?php

namespace App\Http\Controllers;

use App\Cv\CvPageCheck;
use App\Http\Requests\AiSettingsRequest;
use App\Models\ProfileSnapshot;
use App\Models\SearchKeyword;
use App\Models\WatchedPage;
use App\Profile\ProfileImporter;
use App\Profile\ProfileImportException;
use App\Settings\AiSettings;
use App\Vacancies\Searching\CostSummary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function index(Request $request, CostSummary $costs): Response
    {
        $ai = AiSettings::load();
        $timezone = config('lamaran.timezone');
        $pantau = $request->query('pantau');

        return Inertia::render('Settings/Index', [
            'importedAt' => ProfileSnapshot::latestImportedAtLabel(),
            'profilePath' => config('lamaran.profile_path'),
            // API key tidak pernah dikirim ke browser; hanya ada atau tidaknya.
            'ai' => [
                'enabled' => $ai->enabled,
                'model' => $ai->model,
                'engine' => $ai->engine,
                'per_run' => $ai->perRun,
                'per_day' => $ai->perDay,
                'blocked_domains' => implode("\n", $ai->blockedDomains),
                'analysis_model' => $ai->analysisModel,
                'analysis_per_run' => $ai->analysisPerRun,
                'analysis_per_day' => $ai->analysisPerDay,
                'key_present' => AiSettings::keyPresent(),
                'engines' => AiSettings::engines(),
                'cost' => ['today' => $costs->today(), 'month' => $costs->month()],
            ],
            'keywords' => SearchKeyword::orderBy('query')->get()->map(fn (SearchKeyword $k) => [
                'id' => $k->id,
                'query' => $k->query,
                'active' => $k->active,
                'last_used_on' => $k->last_used_at?->setTimezone($timezone)->toDateString(),
            ]),
            'watched' => WatchedPage::orderBy('id')->get()->map(fn (WatchedPage $p) => [
                'id' => $p->id,
                'url' => $p->url,
                'company' => $p->company,
                'active' => $p->active,
                'last_checked_at' => $p->last_checked_at?->setTimezone($timezone)->format('Y-m-d H:i'),
                'last_result' => $p->last_result,
            ]),
            'prefillWatch' => is_string($pantau) && preg_match('#^https?://#i', $pantau) ? mb_substr($pantau, 0, 500) : null,
        ]);
    }

    public function updateAi(AiSettingsRequest $request): RedirectResponse
    {
        AiSettings::save([
            'enabled' => $request->boolean('enabled'),
            'model' => $request->validated('model'),
            'engine' => $request->validated('engine'),
            'per_run' => (int) $request->validated('per_run'),
            'per_day' => (int) $request->validated('per_day'),
            'analysis_model' => $request->validated('analysis_model'),
            'analysis_per_run' => $request->has('analysis_per_run') ? (int) $request->validated('analysis_per_run') : null,
            'analysis_per_day' => $request->has('analysis_per_day') ? (int) $request->validated('analysis_per_day') : null,
            // Tanpa isian daftar blokir sama sekali, daftar lama dipertahankan (bukan dikosongkan).
            'blocked_domains' => $request->has('blocked_domains') ? $request->blockedDomains() : AiSettings::load()->blockedDomains,
        ]);

        return back()->with('flash.success', 'Pengaturan mode AI disimpan.');
    }

    public function import(ProfileImporter $importer, CvPageCheck $pageCheck): RedirectResponse
    {
        try {
            $importer->import(config('lamaran.profile_path'));
        } catch (ProfileImportException $e) {
            return redirect('/pengaturan')->with(
                'flash.error',
                "Impor gagal. Dokumen lama tetap dipakai.\n- ".implode("\n- ", $e->problems()),
            );
        }

        $warnings = $pageCheck->recordLatest();
        $message = 'Dokumen profil berhasil diimpor.';

        if ($warnings !== []) {
            $message .= ' Perhatikan: '.implode('; ', $warnings).'.';
        }

        return redirect('/pengaturan')->with('flash.success', $message);
    }
}
