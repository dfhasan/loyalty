<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BrandingController;
use App\Http\Controllers\Admin\CardController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Auth\AcceptInvitationController;
use App\Http\Controllers\Admin\ProgramController;
use App\Http\Controllers\Admin\ProgramPosterController;
use App\Http\Controllers\Public\CardPageController;
use App\Http\Controllers\Public\EnrollmentController;
use App\Http\Controllers\Admin\TransactionController;
use App\Http\Controllers\Admin\ProgramItemController;
use App\Http\Controllers\Api\V1\ScanController;
use App\Http\Controllers\CardImageController;
use App\Http\Controllers\ScannerController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Platform\BusinessController as PlatformBusinessController;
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

// Team invitation links (mailed). Open to guests; the token is the credential.
Route::get('/invitations/{token}', [AcceptInvitationController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:30,1')->name('invitations.accept');
Route::post('/invitations/{token}', [AcceptInvitationController::class, 'store'])
    ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:10,1')->name('invitations.store');

// Public enrollment and the customer's card page. Guests: records are looked up explicitly, never via tenant scope.
Route::middleware('public.headers')->group(function () {
    Route::get('/join/thanks', [EnrollmentController::class, 'thanks'])->name('join.thanks');
    Route::get('/join/{business:slug}/{program}', [EnrollmentController::class, 'show'])
        ->whereNumber('program')->middleware('throttle:60,1')->name('join.show');
    Route::post('/join/{business:slug}/{program}', [EnrollmentController::class, 'store'])
        ->whereNumber('program')->middleware('throttle:enroll')->name('join.store');
    Route::get('/join/{business:slug}/{program}/sent', [EnrollmentController::class, 'existing'])
        ->whereNumber('program')->middleware('throttle:60,1')->name('join.existing');

    Route::get('/c/{publicToken}', [CardPageController::class, 'show'])
        ->where('publicToken', '[A-Za-z0-9_-]{20,128}')->middleware('throttle:60,1')->name('card.show');
    Route::get('/c/{publicToken}/state', [CardPageController::class, 'state'])
        ->where('publicToken', '[A-Za-z0-9_-]{20,128}')->middleware('throttle:60,1')->name('card.state');
});

Route::get('/img/strip/{serial}/{scale}.png', [CardImageController::class, 'strip'])
    ->whereUuid('serial')->whereIn('scale', ['1', '2', '3'])->name('img.strip');
Route::get('/c/{publicToken}/apple.pkpass', ApplePassDownloadController::class)
    ->where('publicToken', '[A-Za-z0-9_-]{20,128}')->middleware('throttle:30,1')->name('wallet.apple.download');

Route::get('/c/{publicToken}/google', GoogleSaveController::class)
    ->where('publicToken', '[A-Za-z0-9_-]{20,128}')->middleware('throttle:30,1')->name('wallet.google.save');
Route::get('/img/logo/{program}.png', [CardImageController::class, 'logo'])->whereNumber('program')->name('img.logo');

Route::get('/img/preview-strip.png', [CardImageController::class, 'preview'])
    ->middleware(['auth', 'employee', 'can:manage-programs'])->name('img.preview-strip');

Route::get('/dashboard', DashboardController::class)->middleware(['auth', 'verified', 'employee'])->name('dashboard');

// Business admin. Tenant scoping comes from the BelongsToBusiness global scope (foreign ids 404).
Route::middleware(['auth', 'verified', 'employee'])->group(function () {
    // Staff scanner: same actions and JSON as /api/v1/scan/*, authenticated by the session.
    Route::middleware('can:scan')->group(function () {
        Route::get('/scanner', ScannerController::class)->name('scanner.index');
        Route::middleware('throttle:scan')->prefix('scanner')->name('scanner.')->group(function () {
            Route::post('lookup', [ScanController::class, 'lookup'])->name('lookup');
            Route::post('stamp', [ScanController::class, 'stamp'])->name('stamp');
            Route::post('redeem', [ScanController::class, 'redeem'])->name('redeem');
        });
    });

    Route::get('/settings/branding', [BrandingController::class, 'edit'])->name('branding.edit');
    Route::post('/settings/branding', [BrandingController::class, 'update'])->name('branding.update');

    Route::middleware('can:manage-programs')->group(function () {
        Route::resource('programs', ProgramController::class)->except('show');
        Route::get('/programs/{program}/poster', ProgramPosterController::class)->name('programs.poster');
        Route::post('/programs/{program}/items', [ProgramItemController::class, 'store'])->name('programs.items.store');
        Route::put('/programs/{program}/items/{item}', [ProgramItemController::class, 'update'])->name('programs.items.update');
        Route::delete('/programs/{program}/items/{item}', [ProgramItemController::class, 'destroy'])->name('programs.items.destroy');
    });

    Route::middleware('can:manage-customers')->group(function () {
        Route::resource('customers', CustomerController::class);
        Route::post('/customers/{customer}/cards', [CardController::class, 'store'])->name('customers.cards.store');
        Route::post('/cards/{card}/adjust', [CardController::class, 'adjust'])->name('cards.adjust');
        Route::post('/cards/{card}/rotate-qr', [CardController::class, 'rotateQr'])->name('cards.rotate-qr');
        Route::patch('/cards/{card}/status', [CardController::class, 'updateStatus'])->name('cards.status');
    });

    Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions.index');
    Route::get('/transactions/export', [TransactionController::class, 'export'])
        ->middleware('can:view-all-transactions')->name('transactions.export');
    Route::get('/audit', [AuditLogController::class, 'index'])->middleware('can:view-audit')->name('audit.index');

    Route::middleware('can:manage-employees')->group(function () {
        Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index');
        Route::post('/employees', [EmployeeController::class, 'store'])->middleware('throttle:20,1')->name('employees.store');
        Route::put('/employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update');
        Route::delete('/employees/{employee}', [EmployeeController::class, 'destroy'])->name('employees.destroy');
        Route::post('/employees/{employee}/resend', [EmployeeController::class, 'resend'])->middleware('throttle:10,1')->name('employees.resend');
    });
});

// Platform administration (no business of its own; every query lifts the tenant scope explicitly).
Route::middleware(['auth', 'verified', 'can:platform-admin'])->prefix('platform')->name('platform.')->group(function () {
    Route::get('/businesses', [PlatformBusinessController::class, 'index'])->name('businesses.index');
    Route::get('/businesses/{business}', [PlatformBusinessController::class, 'show'])->whereNumber('business')->name('businesses.show');
    Route::post('/businesses/{business}/suspend', [PlatformBusinessController::class, 'suspend'])->whereNumber('business')->name('businesses.suspend');
    Route::post('/businesses/{business}/restore', [PlatformBusinessController::class, 'restore'])->whereNumber('business')->name('businesses.restore');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
