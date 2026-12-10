<?php

namespace App\Http\Controllers;

use App\Cv\CvPageCheck;
use App\Models\ProfileSnapshot;
use App\Profile\ProfileImporter;
use App\Profile\ProfileImportException;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Settings/Index', [
            'importedAt' => ProfileSnapshot::latestImportedAtLabel(),
            'profilePath' => config('lamaran.profile_path'),
        ]);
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
