<?php

use App\Http\Controllers\Api\V1\AuthTokenController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\ScanController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('auth/token', [AuthTokenController::class, 'store'])->middleware('throttle:6,1')->name('auth.token');

    Route::middleware(['auth:sanctum', 'employee'])->group(function () {
        Route::get('me', MeController::class)->name('me');

        Route::middleware(['can:scan', 'throttle:scan'])->prefix('scan')->name('scan.')->group(function () {
            Route::post('lookup', [ScanController::class, 'lookup'])->name('lookup');
            Route::post('stamp', [ScanController::class, 'stamp'])->name('stamp');
            Route::post('redeem', [ScanController::class, 'redeem'])->name('redeem');
        });
    });
});
