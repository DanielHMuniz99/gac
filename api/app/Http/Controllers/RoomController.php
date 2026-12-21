<?php

namespace App\Http\Controllers;

use App\Models\Room;
use App\Models\Tenant;
use App\Models\TenantScheduleSetting;
use App\Models\TherapistRoomAssignment;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RoomController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $setting = TenantScheduleSetting::query()->find($tenant->id);
        $rooms = Room::query()->orderBy('name')->get(['uid', 'name', 'is_active']);
        $assignments = TherapistRoomAssignment::query()->with(['therapist:id,uid,name', 'room:id,uid,name'])
            ->orderBy('day_of_week')->orderBy('starts_at')->get()
            ->map(fn (TherapistRoomAssignment $assignment) => [
                'uid' => $assignment->uid,
                'therapist' => $assignment->therapist->only('uid', 'name'),
                'room' => $assignment->room->only('uid', 'name'),
                'day_of_week' => $assignment->day_of_week,
                'starts_at' => substr($assignment->starts_at, 0, 5),
                'ends_at' => substr($assignment->ends_at, 0, 5),
                'is_active' => $assignment->is_active,
            ]);

        return response()->json([
            'reservation_mode' => $setting?->room_reservation_mode ?? 'at_start',
            'rooms' => $rooms,
            'assignments' => $assignments,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->tenant($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);
        $room = Room::query()->create(['name' => trim($data['name']), 'is_active' => true]);

        return response()->json(['room' => $room->only('uid', 'name', 'is_active')], 201);
    }

    public function update(Request $request, string $uid): JsonResponse
    {
        $this->tenant($request);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $room = Room::query()->where('uid', $uid)->firstOrFail();
        $room->is_active = $data['is_active'];
        $room->save();

        return response()->json(['room' => $room->only('uid', 'name', 'is_active')]);
    }

    public function updateMode(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $data = $request->validate(['reservation_mode' => ['required', 'in:advance,at_start']]);
        TenantScheduleSetting::query()->updateOrCreate(
            ['tenant_id' => $tenant->id],
            ['room_reservation_mode' => $data['reservation_mode']],
        );

        return response()->json(['reservation_mode' => $data['reservation_mode']]);
    }

    public function storeAssignment(Request $request): JsonResponse
    {
        $this->tenant($request);
        $data = $request->validate([
            'therapist_uid' => ['required', 'string', 'size:32'],
            'room_uid' => ['required', 'string', 'size:32'],
            'day_of_week' => ['required', 'integer', 'between:0,6'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i'],
        ]);
        if ($data['starts_at'] >= $data['ends_at']) {
            return response()->json(['message' => 'O horário final deve ser posterior ao inicial.'], 422);
        }
        $therapist = User::query()->where('uid', $data['therapist_uid'])->where('role', 'therapist')->where('is_active', true)->firstOrFail();
        $room = Room::query()->where('uid', $data['room_uid'])->where('is_active', true)->firstOrFail();
        $overlap = TherapistRoomAssignment::query()->where('day_of_week', $data['day_of_week'])->where('is_active', true)
            ->where('starts_at', '<', $data['ends_at'])->where('ends_at', '>', $data['starts_at'])
            ->where(fn ($query) => $query->where('room_id', $room->id)->orWhere('therapist_id', $therapist->id))->exists();
        if ($overlap) {
            return response()->json(['message' => 'A sala ou o profissional já têm uma alocação sobreposta nesse período.'], 422);
        }

        $assignment = TherapistRoomAssignment::query()->create([
            'therapist_id' => $therapist->id,
            'room_id' => $room->id,
            'day_of_week' => $data['day_of_week'],
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'],
            'is_active' => true,
        ]);

        return response()->json(['assignment' => ['uid' => $assignment->uid]], 201);
    }

    public function destroyAssignment(Request $request, string $uid): JsonResponse
    {
        $this->tenant($request);
        TherapistRoomAssignment::query()->where('uid', $uid)->firstOrFail()->delete();

        return response()->json(['deleted' => true]);
    }

    private function tenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless($tenant instanceof Tenant, 404);

        return $tenant;
    }
}
