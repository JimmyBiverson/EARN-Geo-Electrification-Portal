<?php

use App\Http\Controllers\FieldSyncController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/field')->group(function () {
    Route::post('/session', [FieldSyncController::class, 'signIn'])->middleware('throttle:portal-login');
    Route::middleware('throttle:180,1,field-sync:')->group(function () {
        Route::delete('/session', [FieldSyncController::class, 'signOut']);
        Route::post('/fixes', [FieldSyncController::class, 'fixes']);
        Route::post('/pending', [FieldSyncController::class, 'backlog']);
        Route::get('/central', [FieldSyncController::class, 'desk']);
        Route::post('/central/assign', [FieldSyncController::class, 'assignIntake'])->middleware('throttle:30,1');
        Route::patch('/central/reports/{report}', [FieldSyncController::class, 'decision'])->whereUuid('report')->middleware('throttle:30,1');
        Route::get('/map-layers', [FieldSyncController::class, 'mapLayers']);
        Route::get('/bootstrap', [FieldSyncController::class, 'bootstrap']);
        Route::put('/reports/{id}', [FieldSyncController::class, 'upload'])->whereUuid('id');
    });
});
