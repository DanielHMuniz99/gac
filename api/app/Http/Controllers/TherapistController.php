<?php

namespace App\Http\Controllers;

use App\Mail\WelcomeTherapist;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class TherapistController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'therapists' => User::where('role', 'therapist')
                ->orderBy('name')
                ->get(['uid', 'name', 'email', 'is_active', 'created_at']),
        ]);
    }

    public function show(string $uid): JsonResponse
    {
        $therapist = User::where('role', 'therapist')->where('uid', $uid)->firstOrFail();

        return response()->json([
            'therapist' => $therapist->only('uid', 'name', 'email', 'is_active', 'must_change_password', 'created_at'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8', 'max:72'],
        ]);

        $therapist = new User($data);
        $therapist->role = 'therapist';
        $therapist->must_change_password = true;
        $therapist->save();
        $therapist->refresh();

        Mail::to($therapist->email)->queue(new WelcomeTherapist($therapist->name));

        return response()->json([
            'therapist' => $therapist->only('uid', 'name', 'email', 'is_active', 'created_at'),
        ], 201);
    }
}
