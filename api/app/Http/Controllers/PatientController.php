<?php

namespace App\Http\Controllers;

use App\Models\Patient;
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
}
