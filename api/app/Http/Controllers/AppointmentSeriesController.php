<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AppointmentCharge;
use App\Models\AppointmentSeries;
use App\Models\Insurance;
use App\Models\Patient;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AppointmentAvailabilityService;
use App\Services\AppointmentRoomReservationService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AppointmentSeriesController extends Controller
{
    public function store(Request $request, AppointmentAvailabilityService $availability, AppointmentRoomReservationService $rooms): JsonResponse
    {
        $data = $request->validate([
            'patient_uid' => ['required', 'string', 'size:32'],
            'therapist_uid' => ['required', 'string', 'size:32'],
            'service_uid' => ['required', 'string', 'size:32'],
            'insurance_uid' => ['nullable', 'string', 'size:32'],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'starts_at' => ['required', 'date_format:H:i'],
            'frequency' => ['required', 'in:once,daily,weekly,monthly'],
            'interval' => ['required', 'integer', 'between:1,52'],
            'weekdays' => ['nullable', 'array', 'max:7'],
            'weekdays.*' => ['required', 'integer', 'between:0,6'],
            'ends_type' => ['required_unless:frequency,once', 'nullable', 'in:date,occurrences'],
            'ends_on' => ['required_if:ends_type,date', 'nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'occurrence_count' => ['required_if:ends_type,occurrences', 'nullable', 'integer', 'between:1,1000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $data['ends_type'] ??= 'occurrences';
        $data['occurrence_count'] ??= 1;

        $startDate = CarbonImmutable::createFromFormat('!Y-m-d', $data['starts_on']);
        if ($data['ends_type'] === 'date' && CarbonImmutable::parse($data['ends_on'])->greaterThan($startDate->addMonths(24))) {
            throw ValidationException::withMessages(['ends_on' => 'A série pode terminar no máximo 24 meses após a primeira data.']);
        }
        $dates = $this->occurrenceDates($data, $startDate);
        if ($dates === []) {
            throw ValidationException::withMessages(['weekdays' => 'A recorrência não gera nenhuma ocorrência com os dados informados.']);
        }
        if ($data['frequency'] === 'weekly' && empty($data['weekdays'])) {
            $data['weekdays'] = [$startDate->dayOfWeek];
        }

        $tenant = $request->attributes->get('tenant');
        $tenantId = $tenant instanceof Tenant ? $tenant->id : null;
        $created = DB::transaction(function () use ($data, $dates, $request, $availability, $rooms, $tenantId): array {
            $therapist = User::query()->where('uid', $data['therapist_uid'])->where('role', 'therapist')->where('is_active', true)->lockForUpdate()->first();
            if (! $therapist) throw ValidationException::withMessages(['therapist_uid' => 'Profissional não encontrado ou inativo.']);
            $patient = Patient::query()->where('uid', $data['patient_uid'])->where('is_active', true)->lockForUpdate()->first();
            if (! $patient) throw ValidationException::withMessages(['patient_uid' => 'Paciente não encontrado ou inativo.']);
            $service = Service::query()->where('uid', $data['service_uid'])->where('is_active', true)->first();
            if (! $service) throw ValidationException::withMessages(['service_uid' => 'Serviço não encontrado ou inativo.']);
            $insurance = null;
            if (! empty($data['insurance_uid'])) {
                $insurance = Insurance::query()->where('uid', $data['insurance_uid'])->where('is_active', true)->first();
                if (! $insurance) throw ValidationException::withMessages(['insurance_uid' => 'Convênio não encontrado ou inativo.']);
            }

            $series = AppointmentSeries::create([
                'patient_id' => $patient->id,
                'therapist_id' => $therapist->id,
                'service_id' => $service->id,
                'insurance_id' => $insurance?->id,
                'created_by' => $request->user()?->id,
                'frequency' => $data['frequency'],
                'interval' => $data['frequency'] === 'once' ? 1 : $data['interval'],
                'weekdays' => $data['frequency'] === 'weekly' ? ($data['weekdays'] ?? [CarbonImmutable::parse($data['starts_on'])->dayOfWeek]) : null,
                'ends_type' => $data['frequency'] === 'once' ? 'occurrences' : $data['ends_type'],
                'ends_date' => $data['frequency'] !== 'once' && $data['ends_type'] === 'date' ? $data['ends_on'] : null,
                'occurrence_count' => $data['frequency'] === 'once' ? 1 : ($data['ends_type'] === 'occurrences' ? $data['occurrence_count'] : null),
                'starts_at' => $data['starts_at'],
                'duration_minutes' => $service->duration_minutes,
            ]);

            $appointmentUids = [];
            foreach ($dates as $date) {
                $start = CarbonImmutable::parse($date.' '.$data['starts_at']);
                $slot = collect($availability->slots($therapist, $start->startOfDay(), $service, $insurance, $tenantId, $patient->id))
                    ->first(fn (array $candidate) => $candidate['starts_at'] === $start->format('H:i'));
                if (! $slot) {
                    throw ValidationException::withMessages(['occurrences' => "A ocorrência de {$start->format('d/m/Y')} às {$start->format('H:i')} não está disponível. Nenhuma sessão da série foi salva."]);
                }
                $isReturn = $insurance && $availability->isFreeReturn($therapist, $patient->id, $insurance, $start);
                $appointment = Appointment::create([
                    'patient_id' => $patient->id,
                    'therapist_id' => $therapist->id,
                    'service_id' => $service->id,
                    'insurance_id' => $insurance?->id,
                    'created_by' => $request->user()?->id,
                    'series_id' => $series->id,
                    'series_occurrence_date' => $date,
                    'starts_at' => $start->toDateTimeString(),
                    'ends_at' => $start->addMinutes((int) $service->duration_minutes)->toDateTimeString(),
                    'status' => 'pending',
                    'appointment_type' => $isReturn ? 'return' : 'consultation',
                    'notes' => isset($data['notes']) ? trim($data['notes']) ?: null : null,
                ]);
                if (! $isReturn && $service->price !== null && (float) $service->price > 0) {
                    AppointmentCharge::create([
                        'appointment_id' => $appointment->id,
                        'description' => $service->name,
                        'amount' => $service->price,
                        'status' => 'pending',
                    ]);
                }
                $rooms->reserve($appointment, $tenantId);
                $appointmentUids[] = $appointment->uid;
            }
            return ['series_uid' => $series->uid, 'appointment_uids' => $appointmentUids];
        });

        return response()->json(['series' => $created], 201);
    }

    /** @return list<string> */
    private function occurrenceDates(array $data, CarbonImmutable $start): array
    {
        if ($data['frequency'] === 'once') return [$start->toDateString()];
        $weekdays = array_values(array_unique(array_map('intval', $data['weekdays'] ?? [$start->dayOfWeek])));
        sort($weekdays);
        $dates = [];
        if ($data['ends_type'] === 'occurrences') {
            $count = (int) $data['occurrence_count'];
            if ($data['frequency'] === 'daily') {
                for ($index = 0; $index < $count; $index++) $dates[] = $start->addDays($index * (int) $data['interval'])->toDateString();
            } elseif ($data['frequency'] === 'weekly') {
                $weekStart = $start->startOfWeek(CarbonImmutable::MONDAY);
                for ($week = 0; count($dates) < $count; $week += (int) $data['interval']) {
                    foreach ($weekdays as $weekday) {
                        $date = $weekStart->addDays($week * 7 + $weekday);
                        if ($date->lessThan($start)) continue;
                        $dates[] = $date->toDateString();
                        if (count($dates) >= $count) break;
                    }
                }
            } else {
                for ($month = 0; count($dates) < $count && $month < $count * (int) $data['interval'] * 8; $month += (int) $data['interval']) {
                    $date = $start->addMonthsNoOverflow($month);
                    if ($date->day === $start->day) $dates[] = $date->toDateString();
                }
            }
            return $dates;
        }

        $until = CarbonImmutable::parse($data['ends_on']);
        for ($date = $start; $date->lessThanOrEqualTo($until) && count($dates) < 1000; $date = $date->addDay()) {
            $daysFromStart = $start->diffInDays($date);
            $monthsFromStart = ((int) $date->format('Y') - (int) $start->format('Y')) * 12 + (int) $date->format('n') - (int) $start->format('n');
            $weeksFromStart = (int) floor($start->startOfWeek(CarbonImmutable::MONDAY)->diffInDays($date->startOfWeek(CarbonImmutable::MONDAY)) / 7);
            $include = match ($data['frequency']) {
                'daily' => $daysFromStart % (int) $data['interval'] === 0,
                'weekly' => $weeksFromStart % (int) $data['interval'] === 0 && in_array($date->dayOfWeek, $weekdays, true),
                'monthly' => $monthsFromStart % (int) $data['interval'] === 0 && $date->day === $start->day,
                default => false,
            };
            if ($include) $dates[] = $date->toDateString();
        }
        return $dates;
    }
}
