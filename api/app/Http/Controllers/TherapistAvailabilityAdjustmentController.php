<?php

namespace App\Http\Controllers;

use App\Models\TherapistAvailabilityBlock;
use App\Models\TherapistAvailabilityOpening;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TherapistAvailabilityAdjustmentController extends Controller
{
    public function index(string $uid): JsonResponse
    {
        $therapist = $this->therapist($uid);

        return response()->json([
            'openings' => TherapistAvailabilityOpening::where('therapist_id', $therapist->id)
                ->where('ends_on', '>=', now()->toDateString())->orderBy('starts_on')->get()
                ->map(fn (TherapistAvailabilityOpening $opening) => [
                    'uid' => $opening->uid,
                    'starts_on' => $opening->starts_on,
                    'ends_on' => $opening->ends_on,
                    'starts_at' => substr($opening->starts_at, 0, 5),
                    'ends_at' => substr($opening->ends_at, 0, 5),
                    'slot_minutes' => $opening->slot_minutes,
                ]),
            'blocks' => TherapistAvailabilityBlock::where('therapist_id', $therapist->id)
                ->where('ends_at', '>=', now())->orderBy('starts_at')->get()
                ->map(fn (TherapistAvailabilityBlock $block) => [
                    'uid' => $block->uid,
                    'starts_at' => CarbonImmutable::parse($block->starts_at)->format('Y-m-d\\TH:i'),
                    'ends_at' => CarbonImmutable::parse($block->ends_at)->format('Y-m-d\\TH:i'),
                    'reason' => $block->reason,
                ]),
        ]);
    }

    public function storeOpening(Request $request, string $uid): JsonResponse
    {
        $therapist = $this->therapist($uid);
        $data = $request->validate([
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i'],
            'slot_minutes' => ['required', 'integer', 'in:30,45,60,90,120'],
        ]);

        $startDate = CarbonImmutable::parse($data['starts_on']);
        $endDate = CarbonImmutable::parse($data['ends_on']);
        $startMinute = $this->minutes($data['starts_at']);
        $endMinute = $this->minutes($data['ends_at']);
        if ($endDate->diffInDays($startDate) > 90 || $startMinute >= $endMinute) {
            return response()->json(['message' => 'Confira o período e a faixa de horário.'], 422);
        }

        $duration = $data['slot_minutes'];
        if ($endMinute - $startMinute < $duration) {
            return response()->json(['message' => 'A faixa deve comportar ao menos uma vaga completa.'], 422);
        }
        $dates = new \DatePeriod($startDate, new \DateInterval('P1D'), $endDate->addDay());
        $today = CarbonImmutable::today();
        $count = 0;
        foreach ($dates as $date) {
            $day = CarbonImmutable::instance($date);
            for ($minute = $startMinute; $minute + $duration <= $endMinute; $minute += $duration) {
                if ($day->isAfter($today) || $minute >= now()->hour * 60 + now()->minute) $count++;
            }
        }
        if ($count < 1 || $count > 1000) {
            return response()->json(['message' => 'A abertura deve gerar entre 1 e 1.000 vagas futuras.'], 422);
        }

        $overlap = TherapistAvailabilityOpening::where('therapist_id', $therapist->id)
            ->where('starts_on', '<=', $data['ends_on'])->where('ends_on', '>=', $data['starts_on'])
            ->where('starts_at', '<', $data['ends_at'])->where('ends_at', '>', $data['starts_at'])->exists();
        if ($overlap) return response()->json(['message' => 'Já existe uma abertura sobreposta nesse período.'], 422);

        $opening = TherapistAvailabilityOpening::create(['therapist_id' => $therapist->id, ...$data]);
        return response()->json(['opening' => $opening], 201);
    }

    public function destroyOpening(string $uid, string $openingUid): JsonResponse
    {
        $therapist = $this->therapist($uid);
        TherapistAvailabilityOpening::where('therapist_id', $therapist->id)->where('uid', $openingUid)->firstOrFail()->delete();
        return response()->json(['message' => 'Abertura removida.']);
    }

    public function storeBlock(Request $request, string $uid): JsonResponse
    {
        $therapist = $this->therapist($uid);
        $data = $request->validate([
            'starts_at' => ['required', 'date_format:Y-m-d\\TH:i', 'after_or_equal:now'],
            'ends_at' => ['required', 'date_format:Y-m-d\\TH:i', 'after:starts_at'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $overlap = TherapistAvailabilityBlock::where('therapist_id', $therapist->id)
            ->where('starts_at', '<', $data['ends_at'])->where('ends_at', '>', $data['starts_at'])->exists();
        if ($overlap) return response()->json(['message' => 'Já existe um bloqueio sobreposto nesse período.'], 422);
        $block = TherapistAvailabilityBlock::create(['therapist_id' => $therapist->id, ...$data]);
        return response()->json(['block' => $block], 201);
    }

    public function destroyBlock(string $uid, string $blockUid): JsonResponse
    {
        $therapist = $this->therapist($uid);
        TherapistAvailabilityBlock::where('therapist_id', $therapist->id)->where('uid', $blockUid)->firstOrFail()->delete();
        return response()->json(['message' => 'Bloqueio removido.']);
    }

    private function therapist(string $uid): User
    {
        return User::where('role', 'therapist')->where('uid', $uid)->firstOrFail();
    }

    private function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));
        return $hours * 60 + $minutes;
    }
}
