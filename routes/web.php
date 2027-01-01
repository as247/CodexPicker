<?php

use App\Http\Controllers\MarkdownPageController;
use App\Livewire\ModelsPage;
use App\Livewire\ProvidersPage;
use Illuminate\Support\Facades\Route;

Route::view('/', 'pages.home')->name('home');
Route::get('/terms', [MarkdownPageController::class, 'terms'])->name('terms');
Route::get('/privacy', [MarkdownPageController::class, 'privacy'])->name('privacy');

Route::livewire('/providers', ProvidersPage::class)->name('providers');
Route::livewire('/providers/{slug}', ModelsPage::class)->name('provider');
Route::livewire('/models', ModelsPage::class)->name('models');
