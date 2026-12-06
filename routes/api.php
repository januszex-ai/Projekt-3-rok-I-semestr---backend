<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\ReportController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', HealthController::class);
    Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/{report}', [ReportController::class, 'show'])->whereNumber('report')->name('reports.show');

    Route::prefix('auth')->name('auth.')->controller(AuthController::class)->group(function () {
        Route::post('/register', 'register')->name('register');
        Route::post('/login', 'login')->middleware('throttle:login')->name('login');
        Route::post('/logout', 'logout')->middleware('auth:sanctum')->name('logout');
        Route::get('/me', 'me')->middleware(['auth:sanctum', 'active'])->name('me');
    });
});
