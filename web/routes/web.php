<?php

use App\Http\Controllers\FieldSyncController;
use App\Http\Controllers\LineProposalController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\WorkspaceController;
use App\Spatial;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', [SessionController::class, 'create'])->name('login');
Route::post('/login', [SessionController::class, 'store'])->middleware(['guest', 'throttle:6,1'])->name('login.store');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');
    Route::post('/workspace/nearest', function (Request $request) {
        abort_unless(config('survey.workspaces.'.$request->user()->role), 403);
        $p = $request->validate(['longitude' => 'required|numeric|between:30,36', 'latitude' => 'required|numeric|between:1,5']);
        $result = Spatial::inspect($p['longitude'], $p['latitude']);

        return response()->json(['line' => $result['historical'] ?? null])->header('Cache-Control', 'private, no-store');
    })->middleware('throttle:90,1');
    Route::get('/workspace/proposals', [LineProposalController::class, 'index']);
    Route::put('/workspace/proposals/{id}', [LineProposalController::class, 'save'])->whereUuid('id')->middleware('throttle:60,1');
    Route::view('/offline-map', 'survey.offline');
    Route::get('/workspace/tracks', [FieldSyncController::class, 'tracks']);
    Route::get('/workspace', [WorkspaceController::class, 'index'])->name('workspace');
    Route::get('/workspace/location', [WorkspaceController::class, 'location'])->middleware('throttle:120,1,location:')->name('workspace.location');
    Route::get('/reports/export/{format}', [WorkspaceController::class, 'export'])->name('reports.export');
    Route::post('/reports', [WorkspaceController::class, 'store'])->name('reports.store');
    Route::get('/reports/{report}/photo', [WorkspaceController::class, 'photo'])->name('reports.photo');
    Route::patch('/reports/{report}/review', [WorkspaceController::class, 'review'])->name('reports.review');
    Route::patch('/reports/{report}/outcome', [WorkspaceController::class, 'outcome'])->name('reports.outcome');
    Route::patch('/reports/{report}/resubmit', [WorkspaceController::class, 'resubmit'])->name('reports.resubmit');
});
