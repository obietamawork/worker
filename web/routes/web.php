<?php

use App\Http\Controllers\AnswerBankController;
use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\CoverLetterController;
use App\Http\Controllers\CvController;
use App\Http\Controllers\SearchKeywordController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\VacancyActionController;
use App\Http\Controllers\VacancyController;
use App\Http\Controllers\WatchedPageController;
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
Route::put('/pengaturan/ai', [SettingsController::class, 'updateAi'])->name('settings.ai');
Route::post('/pengaturan/kata-kunci', [SearchKeywordController::class, 'store'])->name('keywords.store');
Route::put('/pengaturan/kata-kunci/{keyword}', [SearchKeywordController::class, 'update'])->whereNumber('keyword')->name('keywords.update');
Route::delete('/pengaturan/kata-kunci/{keyword}', [SearchKeywordController::class, 'destroy'])->whereNumber('keyword')->name('keywords.destroy');
Route::post('/pengaturan/pantauan', [WatchedPageController::class, 'store'])->name('watched.store');
Route::put('/pengaturan/pantauan/{page}', [WatchedPageController::class, 'update'])->whereNumber('page')->name('watched.update');
Route::delete('/pengaturan/pantauan/{page}', [WatchedPageController::class, 'destroy'])->whereNumber('page')->name('watched.destroy');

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

Route::get('/lowongan', [VacancyController::class, 'index'])->name('vacancies.index');
Route::post('/lowongan/cek-pantauan', [VacancyController::class, 'checkWatched'])->name('vacancies.check-watched');
Route::post('/lowongan/cari-ai', [VacancyController::class, 'searchAi'])->name('vacancies.search-ai');
Route::post('/lowongan/analisis', [VacancyController::class, 'analyze'])->name('vacancies.analyze');
Route::get('/lowongan/{vacancy}', [VacancyController::class, 'show'])->whereNumber('vacancy')->name('vacancies.show');
Route::put('/lowongan/{vacancy}', [VacancyController::class, 'update'])->whereNumber('vacancy')->name('vacancies.update');
Route::post('/lowongan/{vacancy}/sembunyikan', [VacancyController::class, 'hide'])->whereNumber('vacancy')->name('vacancies.hide');
Route::post('/lowongan/{vacancy}/tampilkan', [VacancyController::class, 'unhide'])->whereNumber('vacancy')->name('vacancies.unhide');
Route::post('/lowongan/{vacancy}/surat', [VacancyActionController::class, 'letter'])->whereNumber('vacancy')->name('vacancies.letter');
Route::post('/lowongan/{vacancy}/dilamar', [VacancyActionController::class, 'applied'])->whereNumber('vacancy')->name('vacancies.applied');
Route::post('/lowongan/{vacancy}/analisis', [VacancyController::class, 'analyzeOne'])->whereNumber('vacancy')->name('vacancies.analyze-one');
