<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AppointmentCharge;
use App\Models\AppointmentRoomReservation;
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

class AppointmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'date' => ['nullable', 'required_without:from', 'prohibits:from,to', 'date_format:Y-m-d'],
            'from' => ['nullable', 'required_without:date', 'date_format:Y-m-d'],
            'to' => ['nullable', 'required_without:date', 'date_format:Y-m-d', 'after_or_equal:from'],
            'scope' => ['nullable', 'in:all,mine'],
        ]);
        $from = CarbonImmutable::createFromFormat('!Y-m-d', $data['date'] ?? $data['from']);
        $to = CarbonImmutable::createFromFormat('!Y-m-d', $data['date'] ?? $data['to']);
        if ($from->diffInDays($to) > 41) {
            throw ValidationException::withMessages(['to' => 'O período pode ter no máximo 42 dias.']);
        }
        $query = Appointment::query()->with(['patient:id,uid,name', 'therapist:id,uid,name', 'service:id,uid,name,duration_minutes', 'insurance:id,uid,name', 'charge', 'participants:id,uid,name', 'roomReservation.room'])
            ->where('starts_at', '>=', $from->startOfDay()->toDateTimeString())
            ->where('starts_at', '<', $to->addDay()->startOfDay()->toDateTimeString());
        $userId = auth()->id();
        $query->where(function ($visible) use ($userId): void {
            $visible->where('visibility', 'public')
                ->orWhere('created_by', $userId)
                ->orWhereHas('participants', fn ($participants) => $participants->where('users.id', $userId));
        });
        if (($data['scope'] ?? 'all') === 'mine') {
            if (auth()->user()->role === 'therapist') {
                $query->where(fn ($mine) => $mine->where('therapist_id', auth()->id())
                    ->orWhereHas('participants', fn ($participants) => $participants->where('users.id', auth()->id())));
            } else {
                $query->where('created_by', auth()->id());
            }
        }
        $appointments = $query->orderBy('starts_at')->get();

        return response()->json(['appointments' => $appointments->map(fn (Appointment $appointment) => $this->present($appointment))]);
    }

    public function store(Request $request, AppointmentAvailabilityService $availability, AppointmentRoomReservationService $rooms): JsonResponse
    {
        $data = $request->validate([
            'type' => ['nullable', 'in:service,event'],
            'patient_uid' => ['required_without:type', 'required_if:type,service', 'nullable', 'string', 'size:32'],
            'therapist_uid' => ['required_without:type', 'required_if:type,service', 'nullable', 'string', 'size:32'],
            'service_uid' => ['required_without:type', 'required_if:type,service', 'nullable', 'string', 'size:32'],
            'insurance_uid' => ['nullable', 'string', 'size:32'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'starts_at' => ['required', 'date_format:H:i'],
            'event_title' => ['required_if:type,event', 'nullable', 'string', 'max:180'],
            'visibility' => ['required_if:type,event', 'nullable', 'in:public,private'],
            'participant_uids' => ['nullable', 'array', 'max:50'],
            'participant_uids.*' => ['required', 'string', 'size:32'],
            'duration_minutes' => ['nullable', 'integer', 'min:10', 'max:720'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        if (($data['type'] ?? 'service') === 'event') {
            $participants = User::query()->whereIn('uid', array_unique($data['participant_uids'] ?? []))
                ->where('role', 'therapist')->where('is_active', true)->get();
            if ($participants->count() !== count(array_unique($data['participant_uids'] ?? []))) {
                throw ValidationException::withMessages(['participant_uids' => 'Um ou mais profissionais não foram encontrados ou estão inativos.']);
            }
            if (($data['visibility'] ?? 'public') === 'public' && $participants->isEmpty()) {
                throw ValidationException::withMessages(['participant_uids' => 'Selecione ao menos um profissional para um evento público.']);
            }

            $start = CarbonImmutable::parse($data['date'].' '.$data['starts_at']);
            if ($start->lessThanOrEqualTo(CarbonImmutable::now())) {
                throw ValidationException::withMessages(['starts_at' => 'Não é possível criar um evento em um horário passado.']);
            }
            if (trim($data['event_title']) === '') {
                throw ValidationException::withMessages(['event_title' => 'Informe um nome para o evento.']);
            }
            $duration = (int) ($data['duration_minutes'] ?? 60);
            $appointment = DB::transaction(function () use ($data, $request, $participants, $start, $duration): Appointment {
                $lockedParticipants = User::query()->whereIn('id', $participants->modelKeys())->lockForUpdate()->get();
                if ($lockedParticipants->count() !== $participants->count() || $lockedParticipants->contains(fn (User $user) => ! $user->is_active || $user->role !== 'therapist')) {
                    throw ValidationException::withMessages(['participant_uids' => 'Um ou mais profissionais ficaram indisponíveis. Atualize a lista e tente novamente.']);
                }
                $end = $start->addMinutes($duration);
                $conflict = Appointment::query()->whereIn('status', Appointment::OCCUPYING_STATUSES)
                    ->where('starts_at', '<', $end->toDateTimeString())->where('ends_at', '>', $start->toDateTimeString())
                    ->where(function ($query) use ($participants): void {
                        $query->whereIn('therapist_id', $participants->modelKeys())
                            ->orWhereHas('participants', fn ($related) => $related->whereIn('users.id', $participants->modelKeys()));
                    })->exists();
                if ($conflict) {
                    throw ValidationException::withMessages(['starts_at' => 'Um dos profissionais já tem um compromisso nesse período. Escolha outro horário.']);
                }
                $appointment = Appointment::create([
                    'created_by' => $request->user()?->id,
                    'starts_at' => $start->toDateTimeString(),
                    'ends_at' => $end->toDateTimeString(),
                    'status' => 'pending',
                    'appointment_type' => 'event',
                    'event_title' => trim($data['event_title']),
                    'visibility' => $data['visibility'],
                    'notes' => isset($data['notes']) ? trim($data['notes']) ?: null : null,
                    'therapist_id' => $participants->first()?->id,
                ]);
                $appointment->participants()->sync($participants->modelKeys());
                return $appointment;
            });

            return response()->json(['appointment' => $this->present($appointment->load(['patient', 'therapist', 'service', 'insurance', 'charge', 'participants']))], 201);
        }

        $tenant = $request->attributes->get('tenant');
        $tenantId = $tenant instanceof Tenant ? $tenant->id : null;
        $appointment = DB::transaction(function () use ($data, $request, $availability, $rooms, $tenantId): Appointment {
            $therapist = User::where('uid', $data['therapist_uid'])->where('role', 'therapist')->where('is_active', true)->lockForUpdate()->first();
            if (! $therapist) throw ValidationException::withMessages(['therapist_uid' => 'Profissional não encontrado ou inativo.']);

            $patient = Patient::where('uid', $data['patient_uid'])->where('is_active', true)->lockForUpdate()->first();
            if (! $patient) throw ValidationException::withMessages(['patient_uid' => 'Paciente não encontrado ou inativo.']);

            $service = Service::where('uid', $data['service_uid'])->where('is_active', true)->first();
            if (! $service) throw ValidationException::withMessages(['service_uid' => 'Serviço não encontrado ou inativo.']);

            $insurance = null;
            if (! empty($data['insurance_uid'])) {
                $insurance = Insurance::where('uid', $data['insurance_uid'])->where('is_active', true)->first();
                if (! $insurance) throw ValidationException::withMessages(['insurance_uid' => 'Convênio não encontrado ou inativo.']);
            }

            $start = CarbonImmutable::parse($data['date'].' '.$data['starts_at']);
            $startLabel = $start->format('H:i');
            $slots = $availability->slots($therapist, $start->startOfDay(), $service, $insurance, $tenantId, $patient->id);
            $isAvailable = collect($slots)->contains(fn (array $slot) => $slot['starts_at'] === $startLabel);
            if (! $isAvailable) {
                throw ValidationException::withMessages(['starts_at' => 'Esse horário não está mais disponível. Atualize a disponibilidade e escolha outro horário.']);
            }
            $isReturn = $insurance && $availability->isFreeReturn($therapist, $patient->id, $insurance, $start);

            $appointment = Appointment::create([
                'patient_id' => $patient->id,
                'therapist_id' => $therapist->id,
                'service_id' => $service->id,
                'insurance_id' => $insurance?->id,
                'created_by' => $request->user()?->id,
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
            return $appointment;
        });

        $appointment->load(['patient', 'therapist', 'service', 'insurance', 'charge', 'participants', 'roomReservation.room']);
        return response()->json(['appointment' => $this->present($appointment)], 201);
    }

    public function updateStatus(Request $request, string $uid, AppointmentRoomReservationService $rooms): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:confirmed,in_progress,completed,cancelled'],
            'room_uid' => ['nullable', 'string', 'size:32'],
        ]);
        $tenant = $request->attributes->get('tenant');
        $tenantId = $tenant instanceof Tenant ? $tenant->id : null;
        $appointment = DB::transaction(function () use ($request, $uid, $data, $rooms, $tenantId): Appointment {
            $appointment = Appointment::where('uid', $uid)->lockForUpdate()->firstOrFail();
            $user = $request->user();
            if ($user->role === 'therapist') {
                $canManage = $appointment->appointment_type === 'event'
                    ? $appointment->created_by === $user->id || $appointment->participants()->whereKey($user->id)->exists()
                    : $appointment->therapist_id === $user->id;
                if (! $canManage) abort(403);
            }

            $allowed = [
                'pending' => ['confirmed', 'cancelled'],
                'confirmed' => ['in_progress', 'cancelled'],
                'in_progress' => ['completed', 'cancelled'],
            ];
            if (! in_array($data['status'], $allowed[$appointment->status] ?? [], true)) {
                throw ValidationException::withMessages(['status' => 'Essa mudança de situação não é permitida.']);
            }
            if (in_array($data['status'], ['in_progress', 'completed'], true) && now()->lt($appointment->starts_at)) {
                throw ValidationException::withMessages(['status' => 'O atendimento ainda não chegou ao horário de início.']);
            }
            $appointment->status = $data['status'];
            $appointment->save();
            if ($data['status'] === 'in_progress') $rooms->start($appointment, $tenantId, $data['room_uid'] ?? null);
            if (in_array($data['status'], ['completed', 'cancelled'], true)) $rooms->finish($appointment, $data['status']);
            return $appointment;
        });

        return response()->json(['appointment' => $this->present($appointment->load(['patient', 'therapist', 'service', 'insurance', 'charge', 'participants', 'roomReservation.room']))]);
    }

    public function roomOptions(Request $request, string $uid, AppointmentRoomReservationService $rooms): JsonResponse
    {
        $appointment = Appointment::query()->with(['therapist', 'participants'])->where('uid', $uid)->firstOrFail();
        $user = $request->user();
        if ($user->role === 'therapist' && $appointment->therapist_id !== $user->id && ! $appointment->participants->contains('id', $user->id)) abort(403);

        return response()->json(['room_options' => $rooms->options($appointment, $user->role === 'master')]);
    }

    public function reassignRoom(Request $request, string $uid, AppointmentRoomReservationService $rooms): JsonResponse
    {
        $data = $request->validate(['room_uid' => ['required', 'string', 'size:32']]);
        $reservation = DB::transaction(function () use ($uid, $data, $rooms): AppointmentRoomReservation {
            $appointment = Appointment::query()->where('uid', $uid)->lockForUpdate()->firstOrFail();
            if (! in_array($appointment->status, ['pending', 'confirmed'], true)) {
                throw ValidationException::withMessages(['status' => 'A sala só pode ser realocada antes do início do atendimento.']);
            }
            return $rooms->reassign($appointment, $data['room_uid']);
        });

        return response()->json(['reservation' => $reservation->load('room')->room->only('uid', 'name')]);
    }

    private function present(Appointment $appointment): array
    {
        return [
            'uid' => $appointment->uid,
            'patient' => $appointment->patient?->only('uid', 'name'),
            'therapist' => $appointment->therapist?->only('uid', 'name'),
            'participants' => $appointment->relationLoaded('participants') ? $appointment->participants->map(fn (User $user) => $user->only('uid', 'name'))->values() : [],
            'service' => $appointment->service?->only('uid', 'name', 'duration_minutes'),
            'insurance' => $appointment->insurance?->only('uid', 'name'),
            'starts_at' => $appointment->starts_at->format('Y-m-d H:i'),
            'ends_at' => $appointment->ends_at->format('Y-m-d H:i'),
            'status' => $appointment->status,
            'appointment_type' => $appointment->appointment_type,
            'event_title' => $appointment->event_title,
            'visibility' => $appointment->visibility,
            'notes' => $appointment->notes,
            'charge' => $appointment->charge?->only('uid', 'description', 'amount', 'status'),
            'room_reservation_status' => $appointment->roomReservation?->status,
            'room' => $appointment->roomReservation && in_array($appointment->roomReservation->status, ['reserved', 'in_use'], true)
                ? $appointment->roomReservation->room?->only('uid', 'name')
                : null,
        ];
    }
}
