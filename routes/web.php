<?php

use App\Livewire\ModelsPage;
use App\Livewire\ProvidersPage;
use Illuminate\Support\Facades\Route;

Route::view('/', 'pages.home')->name('home');

Route::livewire('/providers', ProvidersPage::class)->name('providers');
Route::livewire('/providers/{slug}', ModelsPage::class)->name('provider');
Route::livewire('/models', ModelsPage::class)->name('models');
