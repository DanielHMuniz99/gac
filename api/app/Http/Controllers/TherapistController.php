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
            'therapists' => User::whereIn('role', ['therapist', 'master'])
                ->orderBy('name')
                ->get(['uid', 'name', 'cpf', 'cellphone', 'birth_date', 'email', 'role', 'is_active', 'must_change_password', 'created_at']),
        ]);
    }

    public function show(string $uid): JsonResponse
    {
        $therapist = User::whereIn('role', ['therapist', 'master'])->where('uid', $uid)->firstOrFail();

        return response()->json([
            'therapist' => $therapist->only('uid', 'name', 'cpf', 'cellphone', 'birth_date', 'email', 'role', 'is_active', 'must_change_password', 'created_at'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $cpf = preg_replace('/\D+/', '', (string) $request->input('cpf', ''));
        $cellphone = preg_replace('/\D+/', '', (string) $request->input('cellphone', ''));
        $request->merge(['cpf' => $cpf, 'cellphone' => $cellphone]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'cpf' => [
                'required',
                'digits:11',
                Rule::unique('users', 'cpf'),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! $this->isValidCpf((string) $value)) {
                        $fail('Informe um CPF válido.');
                    }
                },
            ],
            'cellphone' => ['required', 'regex:/^\d{10,11}$/'],
            'birth_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1900-01-01'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8', 'max:72'],
            'role' => ['required', Rule::in(['therapist', 'master'])],
        ]);

        $therapist = new User($data);
        $therapist->role = $data['role'];
        $therapist->must_change_password = true;
        $therapist->save();
        $therapist->refresh();

        Mail::to($therapist->email)->queue(new WelcomeTherapist($therapist->name));

        return response()->json([
            'therapist' => $therapist->only('uid', 'name', 'cpf', 'cellphone', 'birth_date', 'email', 'role', 'is_active', 'must_change_password', 'created_at'),
        ], 201);
    }

    private function isValidCpf(string $cpf): bool
    {
        if (preg_match('/^(\d)\1{10}$/', $cpf) === 1) {
            return false;
        }

        for ($position = 9; $position <= 10; $position++) {
            $sum = 0;
            for ($index = 0; $index < $position; $index++) {
                $sum += (int) $cpf[$index] * (($position + 1) - $index);
            }
            $digit = ($sum * 10) % 11;
            $digit = $digit === 10 ? 0 : $digit;
            if ($digit !== (int) $cpf[$position]) {
                return false;
            }
        }

        return true;
    }
}
