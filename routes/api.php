<?php

use App\Http\Controllers\Api\V1\AuthTokenController;
use App\Http\Controllers\Api\V1\CardController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\ProgramController;
use App\Http\Controllers\Api\V1\ProgramItemController;
use App\Http\Controllers\Api\V1\ScanController;
use App\Http\Controllers\Api\V1\TransactionController;
use App\Http\Controllers\Wallet\AppleWebServiceController;
use App\Http\Middleware\VerifyApplePassToken;
use Illuminate\Support\Facades\Route;

// Apple Wallet web service: called by iOS devices, authenticated per pass (not Sanctum).
Route::prefix('apple/v1')->name('apple.')->middleware('throttle:120,1')->group(function () {
    Route::middleware(VerifyApplePassToken::class)->group(function () {
        Route::post('devices/{deviceId}/registrations/{passTypeId}/{serial}', [AppleWebServiceController::class, 'register'])->name('register');
        Route::delete('devices/{deviceId}/registrations/{passTypeId}/{serial}', [AppleWebServiceController::class, 'unregister'])->name('unregister');
        Route::get('passes/{passTypeId}/{serial}', [AppleWebServiceController::class, 'latest'])->name('pass');
    });
    Route::get('devices/{deviceId}/registrations/{passTypeId}', [AppleWebServiceController::class, 'updatedSerials'])->name('serials');
    Route::post('log', [AppleWebServiceController::class, 'log'])->name('log');
});

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('auth/token', [AuthTokenController::class, 'store'])->middleware('throttle:6,1')->name('auth.token');

    Route::middleware(['auth:sanctum', 'employee'])->group(function () {
        Route::get('me', MeController::class)->name('me');

        Route::middleware(['can:scan', 'throttle:scan'])->prefix('scan')->name('scan.')->group(function () {
            Route::post('lookup', [ScanController::class, 'lookup'])->name('lookup');
            Route::post('stamp', [ScanController::class, 'stamp'])->name('stamp');
            Route::post('redeem', [ScanController::class, 'redeem'])->name('redeem');
        });

        // CRUD (spec §11). Ids from another business 404 through the tenant scope.
        Route::middleware('throttle:120,1')->group(function () {
            Route::middleware('can:manage-customers')->group(function () {
                Route::apiResource('customers', CustomerController::class);
                Route::get('cards/{card:serial}', [CardController::class, 'show'])->whereUuid('card')->name('cards.show');
                Route::post('cards/{card:serial}/rotate-qr', [CardController::class, 'rotateQr'])->whereUuid('card')->name('cards.rotate-qr');
            });
            Route::middleware('can:manage-programs')->group(function () {
                Route::apiResource('programs', ProgramController::class);
                Route::apiResource('programs.items', ProgramItemController::class)->except('show');
            });
            Route::get('transactions', [TransactionController::class, 'index'])->name('transactions.index');
            Route::get('dashboard/stats', DashboardController::class)->name('dashboard.stats');
        });
    });
});
