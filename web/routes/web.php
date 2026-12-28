<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AgencyRecordController;
use App\Http\Controllers\FieldSyncController;
use App\Http\Controllers\LayerExportController;
use App\Http\Controllers\LineProposalController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SmtpSettingsController;
use App\Http\Controllers\WorkspaceController;
use App\Spatial;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::get('/', [SessionController::class, 'create'])->name('login');
Route::post('/login', [SessionController::class, 'store'])->middleware(['guest', 'throttle:portal-login'])->name('login.store');
Route::middleware('guest')->group(function () {
    Route::get('/register', [AccountController::class, 'registration'])->name('register');
    Route::post('/register', [AccountController::class, 'register'])->middleware('throttle:60,1')->name('register.store');
    Route::get('/password/setup/{token}', [AccountController::class, 'passwordForm'])->name('password.reset');
    Route::post('/password/setup', [AccountController::class, 'setPassword'])->middleware('throttle:6,1')->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');
    Route::get('/email/verify', [AccountController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [AccountController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification', [AccountController::class, 'sendVerification'])
        ->middleware('throttle:3,1')->name('verification.send');
});

Route::middleware(['auth', 'auth.session', 'verified'])->group(function () {
    Route::get('/download/android', function () {
        $apk = 'releases/earn-electrification-portal.apk';
        $disk = Storage::disk('local');
        abort_unless($disk->exists($apk), 404, 'The Android app has not been published yet.');

        return $disk->download($apk, 'earn-electrification-portal.apk', ['Content-Type' => 'application/vnd.android.package-archive']);
    })->name('app.android');
    Route::get('/admin/{section}', [\App\Http\Controllers\CentralDeskController::class,'index'])
        ->whereIn('section',array_keys(\App\Http\Controllers\CentralDeskController::PAGES))->name('central.page');
    Route::post('/admin/intake/assign', [\App\Http\Controllers\CentralDeskController::class,'assignWeb'])->middleware('throttle:30,1')->name('central.assign');
    Route::post('/admin/users/{account}/revoke', [\App\Http\Controllers\CentralDeskController::class,'revoke'])->whereNumber('account')->middleware('throttle:20,1')->name('central.revoke');
    Route::post('/admin/users/{account}/access', [\App\Http\Controllers\CentralDeskController::class,'access'])->whereNumber('account')->middleware('throttle:20,1')->name('central.access');
    Route::get('/admin/users/{account?}', [AccountController::class, 'index'])->whereNumber('account')->name('accounts.index');
    Route::post('/admin/users', [AccountController::class, 'store'])->middleware('throttle:20,1')->name('accounts.store');
    Route::patch('/admin/users/{account}', [AccountController::class, 'update'])->whereNumber('account')->middleware('throttle:30,1')->name('accounts.update');
    Route::post('/admin/users/{account}/invite', [AccountController::class, 'invite'])->whereNumber('account')->middleware('throttle:10,1')->name('accounts.invite');
    Route::get('/admin/settings/smtp', [SmtpSettingsController::class, 'show'])->name('settings.smtp');
    Route::post('/admin/settings/smtp', [SmtpSettingsController::class, 'save'])->middleware('throttle:10,1')->name('settings.smtp.save');
    Route::post('/admin/settings/smtp/test', [SmtpSettingsController::class, 'test'])->middleware('throttle:3,1')->name('settings.smtp.test');
    Route::get('/agency/{layer}', [AgencyRecordController::class, 'index'])->name('agency.index');
    Route::post('/agency/{layer}', [AgencyRecordController::class, 'save'])->middleware('throttle:30,1')->name('agency.save');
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
    Route::get('/layers/export', LayerExportController::class)->middleware('throttle:12,1')->name('layers.export');
    Route::post('/reports', [WorkspaceController::class, 'store'])->name('reports.store');
    Route::get('/reports/{report}/photo', [WorkspaceController::class, 'photo'])->name('reports.photo');
    Route::patch('/reports/{report}/review', [WorkspaceController::class, 'review'])->name('reports.review');
    Route::patch('/reports/{report}/outcome', [WorkspaceController::class, 'outcome'])->name('reports.outcome');
    Route::patch('/reports/{report}/resubmit', [WorkspaceController::class, 'resubmit'])->name('reports.resubmit');
});
