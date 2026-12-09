<?php

use App\Http\Controllers\SettingsController;
use App\Models\ProfileSnapshot;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('Home', [
    'importedAt' => ProfileSnapshot::latestImportedAtLabel(),
]))->name('home');

Route::get('/pengaturan', [SettingsController::class, 'index'])->name('settings');
Route::post('/pengaturan/impor', [SettingsController::class, 'import'])->name('settings.import');
