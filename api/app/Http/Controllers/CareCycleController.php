<?php

namespace App\Http\Controllers;

use App\Models\CareCycle;
use App\Models\Patient;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CareCycleController extends Controller
{
    public function start(Request $request, string $patientUid): JsonResponse
    {
        $patient = Patient::where('uid', $patientUid)->where('is_active', true)->firstOrFail();

        $cycle = CareCycle::where('patient_id', $patient->id)->first();
        $created = $cycle === null;

        if ($created) {
            try {
                $cycle = CareCycle::create(['patient_id' => $patient->id, 'opened_by' => $request->user()->id]);
            } catch (UniqueConstraintViolationException) {
                $cycle = CareCycle::where('patient_id', $patient->id)->firstOrFail();
                $created = false;
            }
        }

        return response()->json(['cycle' => $this->present($cycle)], $created ? 201 : 200);
    }

    public function show(string $uid): JsonResponse
    {
        return response()->json(['cycle' => $this->present(CareCycle::where('uid', $uid)->firstOrFail())]);
    }

    private function present(CareCycle $cycle): array
    {
        $cycle->loadMissing('patient', 'opener');
        $patient = $cycle->patient;

        return [
            'uid' => $cycle->uid,
            'created_at' => $cycle->created_at,
            'opened_by' => $cycle->opener?->name,
            'patient' => [
                'uid' => $patient->uid,
                'name' => $patient->name,
                'birth_date' => $patient->birth_date?->format('Y-m-d'),
                'guardian_name' => $patient->guardian_name,
                'phone' => $patient->phone,
                'email' => $patient->email,
            ],
        ];
    }
}
