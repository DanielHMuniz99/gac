<?php

namespace App\Http\Controllers;

use App\Models\Service;
use App\Models\TherapistService;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TherapistServiceController extends Controller
{
    public function show(string $uid): JsonResponse
    {
        $therapist = $this->therapist($uid);
        $assignments = TherapistService::where('therapist_id', $therapist->id)->where('is_active', true)->pluck('service_id');

        return response()->json([
            'services' => Service::orderBy('name')->get(['uid', 'name', 'duration_minutes', 'is_active']),
            'service_uids' => Service::whereIn('id', $assignments)->orderBy('name')->pluck('uid'),
        ]);
    }

    public function update(Request $request, string $uid): JsonResponse
    {
        $therapist = $this->therapist($uid);
        $data = $request->validate([
            'service_uids' => ['present', 'array', 'max:100'],
            'service_uids.*' => ['required', 'string', 'size:32', 'distinct', 'exists:services,uid'],
        ]);
        $activeUids = Service::where('is_active', true)->pluck('uid')->all();
        foreach ($data['service_uids'] as $serviceUid) {
            if (! in_array($serviceUid, $activeUids, true)) {
                return response()->json(['message' => 'Selecione apenas serviços ativos.'], 422);
            }
        }

        DB::transaction(function () use ($therapist, $data): void {
            TherapistService::where('therapist_id', $therapist->id)->delete();
            foreach ($data['service_uids'] as $serviceUid) {
                $service = Service::where('uid', $serviceUid)->firstOrFail();
                TherapistService::create([
                    'therapist_id' => $therapist->id,
                    'service_id' => $service->id,
                    'is_active' => true,
                ]);
            }
        });

        return $this->show($uid);
    }

    private function therapist(string $uid): User
    {
        return User::where('role', 'therapist')->where('uid', $uid)->firstOrFail();
    }
}
