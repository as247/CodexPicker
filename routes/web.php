<?php

use App\Http\Controllers\MarkdownPageController;
use App\Http\Controllers\SetupScriptController;
use App\Livewire\ModelsPage;
use App\Livewire\ProvidersPage;
use Illuminate\Support\Facades\Route;

Route::view('/', 'pages.home')->name('home');
Route::get('/terms', [MarkdownPageController::class, 'terms'])->name('terms');
Route::get('/privacy', [MarkdownPageController::class, 'privacy'])->name('privacy');

Route::livewire('/providers', ProvidersPage::class)->name('providers');
Route::livewire('/providers/{slug}', ModelsPage::class)->name('provider');
Route::livewire('/models', ModelsPage::class)->name('models');

// Per-config installers, e.g. GET /01MB950GFYQ5YE07S3Z3VRTYEQ.sh
// (ULID = Crockford base32, 26 chars). A well-formed but unknown ID still
// gets the script, which fetches the config API itself and can offer a
// restore from backup when the config is gone, exactly like /setup.sh.
Route::get('/{config}.sh', [SetupScriptController::class, 'shell'])
    ->where('config', '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}')
    ->name('setup.sh');
Route::get('/{config}.ps1', [SetupScriptController::class, 'powershell'])
    ->where('config', '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}')
    ->name('setup.ps1');
