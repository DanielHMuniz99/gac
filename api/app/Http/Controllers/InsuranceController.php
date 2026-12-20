<?php

namespace App\Http\Controllers;

use App\Models\Insurance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InsuranceController extends Controller
{
    private const FIELDS = ['uid', 'name', 'description', 'is_active', 'created_at'];

    public function index(): JsonResponse
    {
        return response()->json([
            'insurances' => Insurance::orderBy('name')->get(self::FIELDS),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('insurances', 'name')],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $insurance = Insurance::create([
            'name' => trim($data['name']),
            'description' => isset($data['description']) ? trim($data['description']) : null,
        ]);

        return response()->json(['insurance' => $insurance->only(self::FIELDS)], 201);
    }
}
