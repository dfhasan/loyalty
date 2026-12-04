<?php

use App\Http\Controllers\CardImageController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Wallet\ApplePassDownloadController;
use App\Http\Controllers\Wallet\GoogleSaveController;
use App\Http\Controllers\ProfileController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});

Route::post('/locale', [LocaleController::class, 'update'])->name('locale.update');

Route::get('/img/strip/{serial}/{scale}.png', [CardImageController::class, 'strip'])
    ->whereUuid('serial')->whereIn('scale', ['1', '2', '3'])->name('img.strip');
Route::get('/c/{publicToken}/apple.pkpass', ApplePassDownloadController::class)
    ->where('publicToken', '[A-Za-z0-9_-]{20,128}')->middleware('throttle:30,1')->name('wallet.apple.download');

Route::get('/c/{publicToken}/google', GoogleSaveController::class)
    ->where('publicToken', '[A-Za-z0-9_-]{20,128}')->middleware('throttle:30,1')->name('wallet.google.save');
Route::get('/img/logo/{program}.png', [CardImageController::class, 'logo'])->whereNumber('program')->name('img.logo');

Route::get('/img/preview-strip.png', [CardImageController::class, 'preview'])
    ->middleware(['auth', 'employee', 'can:manage-programs'])->name('img.preview-strip');

Route::get('/dashboard', function () {
    return Inertia::render('Dashboard');
})->middleware(['auth', 'verified', 'employee'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
