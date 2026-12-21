<?php

namespace App\Http\Controllers;

use App\Models\Insurance;
use App\Models\TherapistInsurance;
use App\Models\TherapistInsuranceAvailability;
use App\Models\TherapistReturnAvailability;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TherapistInsuranceController extends Controller
{
    public function show(string $uid): JsonResponse
    {
        $therapist = $this->therapist($uid);
        $links = TherapistInsurance::where('therapist_id', $therapist->id)->with('insurance')->get();

        return response()->json([
            'insurances' => Insurance::where('is_active', true)->orderBy('name')->get(['uid', 'name']),
            'assignments' => $links->map(fn (TherapistInsurance $link) => [
                'insurance_uid' => $link->insurance->uid,
                'name' => $link->insurance->name,
                'is_active' => $link->is_active,
                'free_return' => $link->free_return,
                'return_days' => $link->return_days,
                'availability' => TherapistInsuranceAvailability::where('therapist_insurance_id', $link->id)
                    ->orderBy('day_of_week')->orderBy('starts_at')->get(['day_of_week', 'starts_at', 'ends_at'])
                    ->map(fn (TherapistInsuranceAvailability $range) => [
                        'day_of_week' => $range->day_of_week,
                        'starts_at' => substr($range->starts_at, 0, 5),
                        'ends_at' => substr($range->ends_at, 0, 5),
                    ]),
                'return_availability' => TherapistReturnAvailability::where('therapist_insurance_id', $link->id)
                    ->orderBy('specific_date')->orderBy('day_of_week')->orderBy('starts_at')->get(['day_of_week', 'specific_date', 'starts_at', 'ends_at', 'is_active'])
                    ->map(fn (TherapistReturnAvailability $range) => [
                        'day_of_week' => $range->day_of_week,
                        'specific_date' => $range->specific_date,
                        'starts_at' => substr($range->starts_at, 0, 5),
                        'ends_at' => substr($range->ends_at, 0, 5),
                        'is_active' => $range->is_active,
                    ]),
            ]),
        ]);
    }

    public function update(Request $request, string $uid): JsonResponse
    {
        $therapist = $this->therapist($uid);
        $data = $request->validate([
            'assignments' => ['present', 'array', 'max:100'],
            'assignments.*.insurance_uid' => ['required', 'string', 'size:32', 'distinct', 'exists:insurances,uid'],
            'assignments.*.availability' => ['present', 'array', 'max:100'],
            'assignments.*.availability.*.day_of_week' => ['required', 'integer', 'between:0,6'],
            'assignments.*.availability.*.starts_at' => ['required', 'date_format:H:i'],
            'assignments.*.availability.*.ends_at' => ['required', 'date_format:H:i'],
            'assignments.*.free_return' => ['required', 'boolean'],
            'assignments.*.return_days' => ['nullable', 'integer', 'between:1,365'],
            'assignments.*.return_availability' => ['present', 'array', 'max:100'],
            'assignments.*.return_availability.*.day_of_week' => ['present', 'nullable', 'integer', 'between:0,6'],
            'assignments.*.return_availability.*.specific_date' => ['present', 'nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'assignments.*.return_availability.*.starts_at' => ['required', 'date_format:H:i'],
            'assignments.*.return_availability.*.ends_at' => ['required', 'date_format:H:i'],
            'assignments.*.return_availability.*.is_active' => ['required', 'boolean'],
        ]);

        $activeUids = Insurance::where('is_active', true)->pluck('uid')->all();
        foreach ($data['assignments'] as $assignmentIndex => $assignment) {
            if (! in_array($assignment['insurance_uid'], $activeUids, true)) {
                return response()->json(['message' => 'Selecione apenas convênios ativos.'], 422);
            }
            foreach ($assignment['availability'] as $rangeIndex => $range) {
                if ($range['starts_at'] >= $range['ends_at']) {
                    return response()->json(['message' => "O fim de cada faixa deve ser posterior ao início (convênio {$assignmentIndex}, faixa {$rangeIndex})."], 422);
                }
            }
            if ($assignment['free_return'] && empty($assignment['return_days'])) {
                return response()->json(['message' => 'Informe o prazo em dias para o retorno gratuito.'], 422);
            }
            $returnGroups = [];
            foreach ($assignment['return_availability'] as $rangeIndex => $range) {
                $hasWeekday = isset($range['day_of_week']);
                $hasDate = ! empty($range['specific_date']);
                if ($hasWeekday === $hasDate) {
                    return response()->json(['message' => "Cada janela de retorno deve indicar um dia da semana ou uma data específica (faixa {$rangeIndex})."], 422);
                }
                if ($range['starts_at'] >= $range['ends_at']) {
                    return response()->json(['message' => "O fim da janela de retorno deve ser posterior ao início (faixa {$rangeIndex})."], 422);
                }
                $key = $hasWeekday ? 'day:'.$range['day_of_week'] : 'date:'.$range['specific_date'];
                $returnGroups[$key][] = $range;
            }
            foreach ($returnGroups as $ranges) {
                $ordered = collect($ranges)->where('is_active', true)->sortBy('starts_at')->values();
                for ($index = 1; $index < $ordered->count(); $index++) {
                    if ($ordered[$index]['starts_at'] < $ordered[$index - 1]['ends_at']) {
                        return response()->json(['message' => 'As janelas de retorno não podem se sobrepor para o mesmo dia ou data.'], 422);
                    }
                }
            }
            foreach (collect($assignment['availability'])->groupBy('day_of_week') as $dayRanges) {
                $ordered = $dayRanges->sortBy('starts_at')->values();
                for ($index = 1; $index < $ordered->count(); $index++) {
                    if ($ordered[$index]['starts_at'] < $ordered[$index - 1]['ends_at']) {
                        return response()->json(['message' => 'As faixas do convênio não podem se sobrepor no mesmo dia.'], 422);
                    }
                }
            }
        }

        DB::transaction(function () use ($therapist, $data): void {
            TherapistInsurance::where('therapist_id', $therapist->id)->delete();
            foreach ($data['assignments'] as $assignment) {
                $insurance = Insurance::where('uid', $assignment['insurance_uid'])->firstOrFail();
                $link = TherapistInsurance::create([
                    'therapist_id' => $therapist->id,
                    'insurance_id' => $insurance->id,
                    'is_active' => true,
                    'free_return' => $assignment['free_return'],
                    'return_days' => $assignment['free_return'] ? $assignment['return_days'] : null,
                ]);
                foreach ($assignment['availability'] as $range) {
                    TherapistInsuranceAvailability::create([
                        'therapist_insurance_id' => $link->id,
                        ...$range,
                    ]);
                }
                foreach ($assignment['return_availability'] as $range) {
                    TherapistReturnAvailability::create([
                        'therapist_insurance_id' => $link->id,
                        ...$range,
                    ]);
                }
            }
        });

        return $this->show($uid);
    }

    private function therapist(string $uid): User
    {
        return User::where('role', 'therapist')->where('uid', $uid)->firstOrFail();
    }
}
