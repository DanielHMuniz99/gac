<?php

namespace App\Http\Controllers;

use App\Models\Patient;
use App\Models\Appointment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class PatientController extends Controller
{
    private const FIELDS = ['uid', 'name', 'birth_date', 'guardian_name', 'phone', 'email', 'is_active', 'created_at'];

    public function index(): JsonResponse
    {
        return response()->json([
            'patients' => Patient::orderBy('name')->get(self::FIELDS),
        ]);
    }

    public function show(string $uid): JsonResponse
    {
        $patient = Patient::where('uid', $uid)->firstOrFail();
        $appointments = Appointment::query()->where('patient_id', $patient->id);
        $appointmentRelations = ['therapist:id,uid,name', 'service:id,uid,name', 'insurance:id,uid,name', 'roomReservation.room:id,uid,name'];
        $now = now();
        $upcomingQuery = (clone $appointments)->whereIn('status', ['pending', 'confirmed'])->where('starts_at', '>=', $now);
        $upcomingCount = (clone $upcomingQuery)->count();
        $upcoming = (clone $upcomingQuery)->with($appointmentRelations)->orderBy('starts_at')->limit(20)->get();
        $recent = (clone $appointments)->where(fn ($query) => $query->where('starts_at', '<', $now)->orWhere('status', 'cancelled'))
            ->with($appointmentRelations)->orderByDesc('starts_at')->limit(30)->get();

        return response()->json([
            'patient' => $patient->only(self::FIELDS),
            'appointments' => [
                'summary' => [
                    'upcoming' => $upcomingCount,
                    'completed' => (clone $appointments)->where('status', 'completed')->count(),
                    'cancelled' => (clone $appointments)->where('status', 'cancelled')->count(),
                ],
                'upcoming' => $upcoming->map(fn (Appointment $appointment) => $this->presentAppointment($appointment)),
                'recent' => $recent->map(fn (Appointment $appointment) => $this->presentAppointment($appointment)),
            ],
        ]);
    }

    public function reactivate(string $uid): JsonResponse
    {
        $patient = Patient::where('uid', $uid)->firstOrFail();
        $patient->is_active = true;
        $patient->save();

        return response()->json(['patient' => $patient->only(self::FIELDS)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'birth_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1900-01-01'],
            'guardian_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
        ]);

        $patient = Patient::create($data)->refresh();

        return response()->json(['patient' => Arr::only($patient->toArray(), self::FIELDS)], 201);
    }

    private function presentAppointment(Appointment $appointment): array
    {
        $reservation = $appointment->roomReservation;

        return [
            'uid' => $appointment->uid,
            'starts_at' => $appointment->starts_at->format('Y-m-d\\TH:i:s'),
            'ends_at' => $appointment->ends_at->format('Y-m-d\\TH:i:s'),
            'status' => $appointment->status,
            'appointment_type' => $appointment->appointment_type,
            'therapist' => $appointment->therapist?->only('uid', 'name'),
            'service' => $appointment->service?->only('uid', 'name'),
            'insurance' => $appointment->insurance?->only('uid', 'name'),
            'room' => $reservation && in_array($reservation->status, ['reserved', 'in_use'], true)
                ? $reservation->room?->only('uid', 'name')
                : null,
        ];
    }
}
