<?php

use App\Http\Controllers\Api\AuthTokenController;
use App\Http\Controllers\Api\ContentController;
use App\Http\Controllers\Api\ContentMetricsController;
use App\Http\Controllers\Api\ContentSyncController;
use App\Http\Controllers\Api\DashboardAnalyticsController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/token', [AuthTokenController::class, 'store'])->middleware('throttle:6,1');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::delete('/auth/token', [AuthTokenController::class, 'destroy']);
    Route::get('/contents', [ContentController::class, 'index']);
    Route::post('/contents', [ContentController::class, 'store'])->middleware('throttle:30,1');
    Route::get('/contents/{id}', [ContentController::class, 'show'])->whereNumber('id');
    Route::get('/contents/{id}/metrics', [ContentMetricsController::class, 'show'])->whereNumber('id');
    Route::get('/contents/{id}/history', [ContentMetricsController::class, 'history'])->whereNumber('id');
    Route::post('/contents/{id}/sync', [ContentMetricsController::class, 'sync'])->whereNumber('id')->middleware('throttle:20,1');
    Route::get('/content-sync/status', [ContentSyncController::class, 'status']);
    Route::get('/content-sync/logs', [ContentSyncController::class, 'logs']);
    Route::post('/content-sync/bulk', [ContentSyncController::class, 'bulk'])->middleware('throttle:10,1');
    Route::get('/dashboard/analytics', DashboardAnalyticsController::class);
});
