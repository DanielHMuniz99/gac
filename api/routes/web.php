<?php

use App\Http\Controllers\AnamnesisTemplateController;
use App\Http\Controllers\CareCycleController;
use App\Http\Controllers\InsuranceController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\PlatformAdminController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\TenantAppearanceController;
use App\Http\Controllers\TenantInvitationController;
use App\Http\Controllers\TherapistController;
use App\Http\Middleware\AuditRequest;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureMaster;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsurePlatformAdminHost;
use App\Http\Middleware\EnsureTenantHost;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::prefix('api')->middleware(AuditRequest::class)->group(function (): void {
    Route::get('/csrf-token', [SessionController::class, 'csrf']);
    Route::prefix('platform')->middleware(EnsurePlatformAdminHost::class)->group(function (): void {
        Route::get('/session', [PlatformAdminController::class, 'session']);
        Route::post('/session', [PlatformAdminController::class, 'login'])->middleware('throttle:5,1');
        Route::delete('/session', [PlatformAdminController::class, 'logout']);
        Route::middleware('auth:platform')->group(function (): void {
            Route::get('/tenants', [PlatformAdminController::class, 'tenants']);
            Route::post('/tenants', [PlatformAdminController::class, 'storeTenant']);
            Route::post('/tenants/{tenant}/retry', [PlatformAdminController::class, 'retryTenant']);
        });
    });
    Route::middleware(EnsureTenantHost::class)->group(function (): void {
        Route::get('/tenant', [SessionController::class, 'tenant']);
        Route::get('/tenant/logo', [TenantAppearanceController::class, 'logo']);
        Route::get('/session', [SessionController::class, 'show']);
        Route::post('/session', [SessionController::class, 'store'])->middleware('throttle:5,1');
        Route::delete('/session', [SessionController::class, 'destroy']);
        Route::post('/invitation/accept', [TenantInvitationController::class, 'accept'])->middleware('throttle:5,1');
        Route::put('/password', [PasswordController::class, 'update'])->middleware(['auth', 'throttle:5,1']);
        Route::middleware([EnsureActiveUser::class, EnsurePasswordChanged::class])->group(function (): void {
            Route::get('/anamnesis-templates', [AnamnesisTemplateController::class, 'index']);
            Route::post('/anamnesis-templates', [AnamnesisTemplateController::class, 'store']);
            Route::get('/patients', [PatientController::class, 'index']);
            Route::get('/insurances', [InsuranceController::class, 'index']);
            Route::get('/services', [ServiceController::class, 'index']);
            Route::post('/patients/{uid}/cycle', [CareCycleController::class, 'start'])->where('uid', '[0-9a-f]{32}');
            Route::get('/cycles/{uid}', [CareCycleController::class, 'show'])->where('uid', '[0-9a-f]{32}');
            Route::get('/anamnesis-templates/{uid}', [AnamnesisTemplateController::class, 'show'])->where('uid', '[0-9a-f]{32}');
        });
        Route::middleware([EnsureMaster::class, EnsurePasswordChanged::class])->group(function (): void {
            Route::post('/settings/appearance', [TenantAppearanceController::class, 'update']);
            Route::get('/therapists', [TherapistController::class, 'index']);
            Route::post('/therapists', [TherapistController::class, 'store']);
            Route::get('/therapists/{uid}', [TherapistController::class, 'show'])->where('uid', '[0-9a-f]{32}');
            Route::post('/patients', [PatientController::class, 'store']);
            Route::post('/insurances', [InsuranceController::class, 'store']);
            Route::post('/services', [ServiceController::class, 'store']);
        });
    });
});
