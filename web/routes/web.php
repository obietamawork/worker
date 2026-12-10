<?php

use App\Http\Controllers\AnswerBankController;
use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\CoverLetterController;
use App\Http\Controllers\SettingsController;
use App\Models\ProfileSnapshot;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('Home', [
    'importedAt' => ProfileSnapshot::latestImportedAtLabel(),
]))->name('home');

Route::get('/pengaturan', [SettingsController::class, 'index'])->name('settings');
Route::post('/pengaturan/impor', [SettingsController::class, 'import'])->name('settings.import');

Route::get('/bank-jawaban', [AnswerBankController::class, 'index'])->name('answer-bank');

Route::get('/lamaran', [ApplicationController::class, 'index'])->name('applications.index');
Route::get('/lamaran/baru', [ApplicationController::class, 'create'])->name('applications.create');
Route::post('/lamaran', [ApplicationController::class, 'store'])->name('applications.store');

Route::get('/cover-letter', [CoverLetterController::class, 'create'])->name('cover-letter.create');
Route::post('/cover-letter/preview', [CoverLetterController::class, 'preview'])->name('cover-letter.preview');
Route::post('/cover-letter/measure', [CoverLetterController::class, 'measure'])->name('cover-letter.measure');
Route::post('/cover-letter/pdf', [CoverLetterController::class, 'pdf'])->name('cover-letter.pdf');
