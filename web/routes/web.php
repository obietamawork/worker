<?php

use App\Http\Controllers\AnswerBankController;
use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\CoverLetterController;
use App\Http\Controllers\CvController;
use App\Http\Controllers\SettingsController;
use App\Models\ProfileSnapshot;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('Home', [
    'importedAt' => ProfileSnapshot::latestImportedAtLabel(),
    'cv' => ProfileSnapshot::cvSummary(),
]))->name('home');

Route::get('/dokumen/{kind}/{lang}', [CvController::class, 'download'])
    ->whereIn('kind', ['cv', 'resume'])
    ->whereIn('lang', ['id', 'en'])
    ->name('cv.download');

Route::get('/pengaturan', [SettingsController::class, 'index'])->name('settings');
Route::post('/pengaturan/impor', [SettingsController::class, 'import'])->name('settings.import');

Route::get('/bank-jawaban', [AnswerBankController::class, 'index'])->name('answer-bank');

Route::get('/lamaran', [ApplicationController::class, 'index'])->name('applications.index');
Route::get('/lamaran/baru', [ApplicationController::class, 'create'])->name('applications.create');
Route::post('/lamaran', [ApplicationController::class, 'store'])->name('applications.store');
Route::get('/lamaran/{application}', [ApplicationController::class, 'show'])->whereNumber('application')->name('applications.show');
Route::put('/lamaran/{application}', [ApplicationController::class, 'update'])->whereNumber('application')->name('applications.update');
Route::post('/lamaran/{application}/status', [ApplicationController::class, 'changeStatus'])->whereNumber('application')->name('applications.status');
Route::get('/lamaran/{application}/surat', [ApplicationController::class, 'letter'])->whereNumber('application')->name('applications.letter');
Route::delete('/lamaran/{application}/riwayat/{event}', [ApplicationController::class, 'destroyEvent'])->whereNumber(['application', 'event'])->scopeBindings()->name('applications.events.destroy');
Route::delete('/lamaran/{application}', [ApplicationController::class, 'destroy'])->whereNumber('application')->name('applications.destroy');

Route::get('/cover-letter', [CoverLetterController::class, 'create'])->name('cover-letter.create');
Route::post('/cover-letter/preview', [CoverLetterController::class, 'preview'])->name('cover-letter.preview');
Route::post('/cover-letter/measure', [CoverLetterController::class, 'measure'])->name('cover-letter.measure');
Route::post('/cover-letter/pdf', [CoverLetterController::class, 'pdf'])->name('cover-letter.pdf');
Route::post('/cover-letter/teks', [CoverLetterController::class, 'recordText'])->name('cover-letter.text');
