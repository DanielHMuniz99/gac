<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class SessionController extends Controller
{
    public function tenant(Request $request): JsonResponse
    {
        $tenant = $request->attributes->get('tenant');

        if ($tenant instanceof Tenant) {
            $name = $tenant->name;
        } elseif (! config('tenancy.enabled')) {
            $name = config('tenancy.first_name');
        } else {
            abort(404);
        }

        return response()->json([
            'name' => $name,
            'appearance' => TenantAppearanceController::data($tenant instanceof Tenant ? $tenant : null),
        ])->header('Cache-Control', 'no-store');
    }

    public function csrf(): JsonResponse
    {
        return response()->json(['token' => csrf_token()]);
    }

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user && ! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $user = null;
        }

        return response()->json(['user' => $user ? $user->only('id', 'name', 'email', 'role', 'must_change_password') : null]);
    }

    public function store(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt([...$credentials, 'is_active' => true])) {
            throw ValidationException::withMessages([
                'email' => 'E-mail ou senha inválidos.',
            ]);
        }

        $request->session()->regenerate();

        return response()->json(['user' => $request->user()->only('id', 'name', 'email', 'role', 'must_change_password')]);
    }

    public function destroy(Request $request): JsonResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Sessão encerrada.']);
    }
}
