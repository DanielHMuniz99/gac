<?php

namespace App\Http\Controllers;

use App\Models\TherapistAvailability;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TherapistAvailabilityController extends Controller
{
    public function show(string $uid): JsonResponse
    {
        $therapist = $this->therapist($uid);

        return response()->json([
            'availability' => TherapistAvailability::where('therapist_id', $therapist->id)
                ->orderBy('day_of_week')->orderBy('starts_at')
                ->get(['uid', 'day_of_week', 'starts_at', 'ends_at'])
                ->map(fn (TherapistAvailability $slot) => [
                    'uid' => $slot->uid,
                    'day_of_week' => $slot->day_of_week,
                    'starts_at' => substr($slot->starts_at, 0, 5),
                    'ends_at' => substr($slot->ends_at, 0, 5),
                ]),
        ]);
    }

    public function update(Request $request, string $uid): JsonResponse
    {
        $therapist = $this->therapist($uid);
        $data = $request->validate([
            'availability' => ['required', 'array', 'max:100'],
            'availability.*.day_of_week' => ['required', 'integer', 'between:0,6'],
            'availability.*.starts_at' => ['required', 'date_format:H:i'],
            'availability.*.ends_at' => ['required', 'date_format:H:i'],
        ]);

        $slots = collect($data['availability']);
        foreach ($slots as $index => $slot) {
            if ($slot['starts_at'] >= $slot['ends_at']) {
                return response()->json([
                    'message' => 'O fim de cada faixa deve ser posterior ao início.',
                    'errors' => ["availability.$index.ends_at" => ['Horário final inválido.']],
                ], 422);
            }
        }

        foreach ($slots->groupBy('day_of_week') as $daySlots) {
            $ordered = $daySlots->sortBy('starts_at')->values();
            for ($index = 1; $index < $ordered->count(); $index++) {
                if ($ordered[$index]['starts_at'] < $ordered[$index - 1]['ends_at']) {
                    return response()->json([
                        'message' => 'As faixas de um mesmo dia não podem se sobrepor.',
                        'errors' => ['availability' => ['Remova a sobreposição entre horários do mesmo dia.']],
                    ], 422);
                }
            }
        }

        DB::transaction(function () use ($therapist, $slots): void {
            TherapistAvailability::where('therapist_id', $therapist->id)->delete();
            foreach ($slots as $slot) {
                TherapistAvailability::create([
                    'therapist_id' => $therapist->id,
                    'day_of_week' => $slot['day_of_week'],
                    'starts_at' => $slot['starts_at'],
                    'ends_at' => $slot['ends_at'],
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
