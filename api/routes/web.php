<?php

use App\Http\Controllers\AnamnesisTemplateController;
use App\Http\Controllers\CareCycleController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\TherapistController;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureMaster;
use App\Http\Middleware\EnsurePasswordChanged;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::prefix('api')->group(function (): void {
    Route::get('/csrf-token', [SessionController::class, 'csrf']);
    Route::get('/session', [SessionController::class, 'show']);
    Route::post('/session', [SessionController::class, 'store'])->middleware('throttle:5,1');
    Route::delete('/session', [SessionController::class, 'destroy']);
    Route::put('/password', [PasswordController::class, 'update'])->middleware(['auth', 'throttle:5,1']);
    Route::middleware([EnsureActiveUser::class, EnsurePasswordChanged::class])->group(function (): void {
        Route::get('/anamnesis-templates', [AnamnesisTemplateController::class, 'index']);
        Route::post('/anamnesis-templates', [AnamnesisTemplateController::class, 'store']);
        Route::get('/patients', [PatientController::class, 'index']);
        Route::post('/patients/{uid}/cycle', [CareCycleController::class, 'start'])->where('uid', '[0-9a-f]{32}');
        Route::get('/cycles/{uid}', [CareCycleController::class, 'show'])->where('uid', '[0-9a-f]{32}');
        Route::get('/anamnesis-templates/{uid}', [AnamnesisTemplateController::class, 'show'])->where('uid', '[0-9a-f]{32}');
    });
    Route::middleware([EnsureMaster::class, EnsurePasswordChanged::class])->group(function (): void {
        Route::get('/therapists', [TherapistController::class, 'index']);
        Route::post('/therapists', [TherapistController::class, 'store']);
        Route::get('/therapists/{uid}', [TherapistController::class, 'show'])->where('uid', '[0-9a-f]{32}');
        Route::post('/patients', [PatientController::class, 'store']);
    });
});
