<?php

namespace App\Http\Controllers;

use App\Models\Room;
use App\Models\RoomBlock;
use App\Models\Tenant;
use App\Models\TenantScheduleSetting;
use App\Models\TherapistRoomMode;
use App\Models\TherapistRoomAssignment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RoomController extends Controller
{
    private const ROOM_FIELDS = ['uid', 'name', 'is_active', 'is_shared', 'type', 'capacity', 'color', 'operational_status', 'resources', 'notes'];

    public function index(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $setting = TenantScheduleSetting::query()->find($tenant->id);
        $rooms = Room::query()->orderBy('name')->get(self::ROOM_FIELDS);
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
        $therapists = User::query()->where('role', 'therapist')->where('is_active', true)->orderBy('name')->get(['id', 'uid', 'name']);
        $explicitModes = TherapistRoomMode::query()->pluck('mode', 'therapist_id');
        $therapistModes = $therapists->map(function (User $therapist) use ($explicitModes): array {
            $mode = $explicitModes[$therapist->id] ?? null;
            if (! in_array($mode, ['fixed', 'dynamic'], true)) {
                $mode = TherapistRoomAssignment::query()->where('therapist_id', $therapist->id)->where('is_active', true)->exists() ? 'fixed' : 'dynamic';
            }
            return ['therapist' => $therapist->only('uid', 'name'), 'mode' => $mode, 'explicit' => isset($explicitModes[$therapist->id])];
        });
        $blocks = RoomBlock::query()->with('room:id,uid,name')->where('is_active', true)->where('ends_at', '>=', now())
            ->orderBy('starts_at')->get()->map(fn (RoomBlock $block) => [
                'uid' => $block->uid, 'room' => $block->room->only('uid', 'name'),
                'starts_at' => $block->starts_at->format('Y-m-d\TH:i'), 'ends_at' => $block->ends_at->format('Y-m-d\TH:i'),
                'reason' => $block->reason,
            ]);

        return response()->json([
            'reservation_mode' => $setting?->room_reservation_mode ?? 'at_start',
            'rooms' => $rooms,
            'assignments' => $assignments,
            'therapist_modes' => $therapistModes,
            'blocks' => $blocks,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->tenant($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['nullable', 'string', 'max:120'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'is_shared' => ['nullable', 'boolean'],
            'operational_status' => ['nullable', 'in:active,maintenance,inactive'],
            'resources' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        $data['name'] = trim($data['name']);
        $data['is_shared'] = $data['is_shared'] ?? false;
        $data['operational_status'] = $data['operational_status'] ?? 'active';
        $room = Room::query()->create($data);

        return response()->json(['room' => $room->only(self::ROOM_FIELDS)], 201);
    }

    public function update(Request $request, string $uid): JsonResponse
    {
        $this->tenant($request);
        $data = $request->validate(['is_active' => ['sometimes', 'boolean'], 'is_shared' => ['sometimes', 'boolean']]);
        $room = Room::query()->where('uid', $uid)->firstOrFail();
        if (array_key_exists('is_active', $data)) $room->is_active = $data['is_active'];
        if (array_key_exists('is_shared', $data)) $room->is_shared = $data['is_shared'];
        $room->save();

        return response()->json(['room' => $room->only(self::ROOM_FIELDS)]);
    }

    public function updateTherapistMode(Request $request, string $uid): JsonResponse
    {
        $this->tenant($request);
        $data = $request->validate(['mode' => ['required', 'in:fixed,dynamic']]);
        $therapist = User::query()->where('uid', $uid)->where('role', 'therapist')->firstOrFail();
        $mode = TherapistRoomMode::query()->updateOrCreate(['therapist_id' => $therapist->id], ['mode' => $data['mode']]);

        return response()->json(['therapist_uid' => $therapist->uid, 'mode' => $mode->mode, 'allocations_preserved' => true]);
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

    public function storeBlock(Request $request): JsonResponse
    {
        $this->tenant($request);
        $data = $request->validate([
            'room_uid' => ['required', 'string', 'size:32'],
            'starts_at' => ['required', 'date_format:Y-m-d\\TH:i'],
            'ends_at' => ['required', 'date_format:Y-m-d\\TH:i', 'after:starts_at'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $block = DB::transaction(function () use ($data): RoomBlock {
            $room = Room::query()->where('uid', $data['room_uid'])->where('is_active', true)->lockForUpdate()->firstOrFail();
            return RoomBlock::query()->create([
                'room_id' => $room->id,
                'starts_at' => CarbonImmutable::parse($data['starts_at']),
                'ends_at' => CarbonImmutable::parse($data['ends_at']),
                'reason' => trim($data['reason'] ?? '') ?: null,
                'is_active' => true,
            ]);
        });

        return response()->json(['block' => ['uid' => $block->uid]], 201);
    }

    public function destroyBlock(Request $request, string $uid): JsonResponse
    {
        $this->tenant($request);
        RoomBlock::query()->where('uid', $uid)->firstOrFail()->delete();

        return response()->json(['deleted' => true]);
    }

    private function tenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless($tenant instanceof Tenant, 404);

        return $tenant;
    }
}
