<?php

namespace App\Http\Controllers;

use App\Models\Insurance;
use App\Models\Patient;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AppointmentAvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppointmentAvailabilityController extends Controller
{
    public function days(Request $request, AppointmentAvailabilityService $availability): JsonResponse
    {
        $data = $request->validate([
            'therapist_uid' => ['required', 'string', 'size:32'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'service_uid' => ['nullable', 'string', 'size:32'],
            'insurance_uid' => ['nullable', 'string', 'size:32'],
            'patient_uid' => ['nullable', 'string', 'size:32'],
        ]);

        $from = CarbonImmutable::createFromFormat('!Y-m-d', $data['from']);
        $to = CarbonImmutable::createFromFormat('!Y-m-d', $data['to']);
        if ($from->diffInDays($to) > 31) return response()->json(['message' => 'Consulte no máximo um mês por vez.'], 422);

        [$therapist, $service, $insurance, $tenantId, $patientId] = $this->resolveContext($request, $data);
        $calendarHolidays = [];
        for ($date = $from; $date->lessThanOrEqualTo($to); $date = $date->addDay()) {
            $holiday = $availability->calendarHoliday($date, $tenantId);
            if ($holiday) $calendarHolidays[] = $holiday;
        }
        return response()->json([
            'from' => $data['from'],
            'to' => $data['to'],
            'available_dates' => $availability->availableDates($therapist, $from, $to, $service, $insurance, $tenantId, $patientId),
            'calendar_holidays' => $calendarHolidays,
        ]);
    }

    public function slots(Request $request, AppointmentAvailabilityService $availability): JsonResponse
    {
        $data = $request->validate([
            'therapist_uid' => ['required', 'string', 'size:32'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'service_uid' => ['nullable', 'string', 'size:32'],
            'insurance_uid' => ['nullable', 'string', 'size:32'],
            'patient_uid' => ['nullable', 'string', 'size:32'],
        ]);

        [$therapist, $service, $insurance, $tenantId, $patientId] = $this->resolveContext($request, $data);
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $data['date']);
        $result = $availability->slotsWithOccupiedIntervals($therapist, $date, $service, $insurance, $tenantId, $patientId);
        $isReturn = $insurance && $patientId !== null
            ? $availability->isFreeReturn($therapist, $patientId, $insurance, $date)
            : false;

        return response()->json([
            'date' => $data['date'],
            'duration_minutes' => $service ? (int) $service->duration_minutes : 30,
            'appointment_type' => $isReturn ? 'return' : 'consultation',
            'calendar_holiday' => $availability->calendarHoliday($date, $tenantId),
            'slots' => $result['slots'],
            'occupied_intervals' => $result['occupied_intervals'],
        ]);
    }

    private function resolveContext(Request $request, array $data): array
    {
        $therapist = User::where('uid', $data['therapist_uid'])->where('role', 'therapist')->where('is_active', true)->first();
        if (! $therapist) abort(404, 'Profissional não encontrado ou inativo.');

        $service = null;
        if (! empty($data['service_uid'])) {
            $service = Service::where('uid', $data['service_uid'])->where('is_active', true)->first();
            if (! $service) abort(404, 'Serviço não encontrado ou inativo.');
        }

        $insurance = null;
        if (! empty($data['insurance_uid'])) {
            $insurance = Insurance::where('uid', $data['insurance_uid'])->where('is_active', true)->first();
            if (! $insurance) abort(404, 'Convênio não encontrado ou inativo.');
        }

        $patientId = null;
        if (! empty($data['patient_uid'])) {
            $patient = Patient::where('uid', $data['patient_uid'])->where('is_active', true)->first();
            if (! $patient) abort(404, 'Paciente não encontrado ou inativo.');
            $patientId = $patient->id;
        }

        $tenant = $request->attributes->get('tenant');
        return [$therapist, $service, $insurance, $tenant instanceof Tenant ? $tenant->id : null, $patientId];
    }
}
