<?php

use App\Http\Controllers\AnamnesisTemplateController;
use App\Http\Controllers\CareCycleController;
use App\Http\Controllers\AppointmentAvailabilityController;
use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\AppointmentSeriesController;
use App\Http\Controllers\InsuranceController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\PlatformAdminController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\TenantAppearanceController;
use App\Http\Controllers\TenantBusinessHoursController;
use App\Http\Controllers\TenantCalendarHolidayController;
use App\Http\Controllers\TenantInvitationController;
use App\Http\Controllers\TherapistController;
use App\Http\Controllers\TherapistAvailabilityController;
use App\Http\Controllers\TherapistAvailabilityAdjustmentController;
use App\Http\Controllers\TherapistInsuranceController;
use App\Http\Controllers\TherapistServiceController;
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
            Route::get('/therapists/{uid}/services', [TherapistServiceController::class, 'show'])->where('uid', '[0-9a-f]{32}');
            Route::get('/availability/slots', [AppointmentAvailabilityController::class, 'slots']);
            Route::get('/availability/days', [AppointmentAvailabilityController::class, 'days']);
            Route::post('/appointments', [AppointmentController::class, 'store']);
            Route::get('/appointments', [AppointmentController::class, 'index']);
            Route::patch('/appointments/{uid}/status', [AppointmentController::class, 'updateStatus'])->where('uid', '[0-9a-f]{32}');
            Route::get('/appointments/{uid}/rooms', [AppointmentController::class, 'roomOptions'])->where('uid', '[0-9a-f]{32}');
            Route::post('/patients/{uid}/cycle', [CareCycleController::class, 'start'])->where('uid', '[0-9a-f]{32}');
            Route::get('/cycles/{uid}', [CareCycleController::class, 'show'])->where('uid', '[0-9a-f]{32}');
            Route::put('/cycles/{uid}/intake-plan', [CareCycleController::class, 'updateIntakePlan'])->where('uid', '[0-9a-f]{32}');
            Route::get('/anamnesis-templates/{uid}', [AnamnesisTemplateController::class, 'show'])->where('uid', '[0-9a-f]{32}');
        });
        Route::middleware([EnsureMaster::class, EnsurePasswordChanged::class])->group(function (): void {
            Route::post('/appointment-series', [AppointmentSeriesController::class, 'store']);
            Route::patch('/appointments/{uid}/room', [AppointmentController::class, 'reassignRoom'])->where('uid', '[0-9a-f]{32}');
            Route::get('/settings/rooms', [RoomController::class, 'index']);
            Route::post('/settings/rooms', [RoomController::class, 'store']);
            Route::patch('/settings/rooms/{uid}', [RoomController::class, 'update'])->where('uid', '[0-9a-f]{32}');
            Route::put('/settings/room-reservation-mode', [RoomController::class, 'updateMode']);
            Route::post('/settings/room-assignments', [RoomController::class, 'storeAssignment']);
            Route::delete('/settings/room-assignments/{uid}', [RoomController::class, 'destroyAssignment'])->where('uid', '[0-9a-f]{32}');
            Route::put('/settings/therapists/{uid}/room-mode', [RoomController::class, 'updateTherapistMode'])->where('uid', '[0-9a-f]{32}');
            Route::post('/settings/room-blocks', [RoomController::class, 'storeBlock']);
            Route::delete('/settings/room-blocks/{uid}', [RoomController::class, 'destroyBlock'])->where('uid', '[0-9a-f]{32}');
            Route::post('/settings/appearance', [TenantAppearanceController::class, 'update']);
            Route::get('/settings/business-hours', [TenantBusinessHoursController::class, 'show']);
            Route::put('/settings/business-hours', [TenantBusinessHoursController::class, 'update']);
            Route::get('/settings/calendar-holidays', [TenantCalendarHolidayController::class, 'show']);
            Route::put('/settings/calendar-holidays', [TenantCalendarHolidayController::class, 'update']);
            Route::get('/therapists', [TherapistController::class, 'index']);
            Route::post('/therapists', [TherapistController::class, 'store']);
            Route::get('/therapists/{uid}', [TherapistController::class, 'show'])->where('uid', '[0-9a-f]{32}');
            Route::get('/therapists/{uid}/availability', [TherapistAvailabilityController::class, 'show'])->where('uid', '[0-9a-f]{32}');
            Route::put('/therapists/{uid}/availability', [TherapistAvailabilityController::class, 'update'])->where('uid', '[0-9a-f]{32}');
            Route::get('/therapists/{uid}/availability-adjustments', [TherapistAvailabilityAdjustmentController::class, 'index'])->where('uid', '[0-9a-f]{32}');
            Route::post('/therapists/{uid}/availability-openings', [TherapistAvailabilityAdjustmentController::class, 'storeOpening'])->where('uid', '[0-9a-f]{32}');
            Route::delete('/therapists/{uid}/availability-openings/{openingUid}', [TherapistAvailabilityAdjustmentController::class, 'destroyOpening'])->where(['uid' => '[0-9a-f]{32}', 'openingUid' => '[0-9a-f]{32}']);
            Route::post('/therapists/{uid}/availability-blocks', [TherapistAvailabilityAdjustmentController::class, 'storeBlock'])->where('uid', '[0-9a-f]{32}');
            Route::delete('/therapists/{uid}/availability-blocks/{blockUid}', [TherapistAvailabilityAdjustmentController::class, 'destroyBlock'])->where(['uid' => '[0-9a-f]{32}', 'blockUid' => '[0-9a-f]{32}']);
            Route::get('/therapists/{uid}/insurances', [TherapistInsuranceController::class, 'show'])->where('uid', '[0-9a-f]{32}');
            Route::put('/therapists/{uid}/insurances', [TherapistInsuranceController::class, 'update'])->where('uid', '[0-9a-f]{32}');
            Route::put('/therapists/{uid}/services', [TherapistServiceController::class, 'update'])->where('uid', '[0-9a-f]{32}');
            Route::post('/patients', [PatientController::class, 'store']);
            Route::get('/patients/{uid}', [PatientController::class, 'show'])->where('uid', '[0-9a-f]{32}');
            Route::post('/patients/{uid}/reactivate', [PatientController::class, 'reactivate'])->where('uid', '[0-9a-f]{32}');
            Route::post('/insurances', [InsuranceController::class, 'store']);
            Route::post('/services', [ServiceController::class, 'store']);
        });
    });
});
