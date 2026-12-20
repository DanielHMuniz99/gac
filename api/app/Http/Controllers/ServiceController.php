<?php

namespace App\Http\Controllers;

use App\Models\Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ServiceController extends Controller
{
    private const FIELDS = ['uid', 'name', 'duration_minutes', 'price', 'is_active', 'created_at'];

    public function index(): JsonResponse
    {
        return response()->json([
            'services' => Service::orderBy('name')->get(self::FIELDS),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('services', 'name')],
            'duration_minutes' => ['required', 'integer', 'between:1,1440'],
            'price' => ['nullable', 'numeric', 'between:0,99999999.99'],
        ]);

        $service = Service::create([
            'name' => trim($data['name']),
            'duration_minutes' => $data['duration_minutes'],
            'price' => $data['price'] ?? null,
        ])->refresh();

        return response()->json(['service' => $service->only(self::FIELDS)], 201);
    }
}
