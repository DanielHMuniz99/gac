<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\TenantMasterSetup;
use App\Services\TenantProvisioningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class PlatformAdminController extends Controller
{
    public function session(): JsonResponse
    {
        $admin = Auth::guard('platform')->user();

        return response()->json([
            'admin' => $admin?->only(['id', 'name', 'email']),
            'local_master_password_enabled' => app(TenantMasterSetup::class)->usesLocalPassword(),
        ]);
    }

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        if (! Auth::guard('platform')->attempt($credentials + ['is_active' => true])) {
            throw ValidationException::withMessages([
                'email' => 'E-mail ou senha inválidos.',
            ]);
        }

        $request->session()->regenerate();

        return $this->session();
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('platform')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Sessão encerrada.']);
    }

    public function tenants(): JsonResponse
    {
        return response()->json([
            'tenants' => Tenant::query()
                ->orderBy('created_at')
                ->get([
                    'id',
                    'name',
                    'slug',
                    'database_name',
                    'is_active',
                    'status',
                    'provisioning_error',
                    'created_at',
                ]),
        ]);
    }

    public function storeTenant(Request $request, TenantProvisioningService $provisioning): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:63', 'regex:/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/', 'not_in:admin'],
            'master_name' => ['required', 'string', 'max:255'],
            'master_email' => ['required', 'email', 'max:255'],
        ]);

        if (Tenant::query()->where('slug', $data['slug'])->exists()) {
            throw ValidationException::withMessages([
                'slug' => 'Este subdomínio já está cadastrado.',
            ]);
        }

        $tenant = $provisioning->create(
            name: trim($data['name']),
            slug: $data['slug'],
            masterName: trim($data['master_name']),
            masterEmail: strtolower(trim($data['master_email'])),
        );

        return response()->json(['tenant' => $tenant], 202);
    }

    public function retryTenant(Tenant $tenant, TenantProvisioningService $provisioning): JsonResponse
    {
        if ($tenant->status !== 'failed') {
            throw ValidationException::withMessages([
                'tenant' => 'Só é possível repetir o provisionamento de empresas com falha.',
            ]);
        }

        return response()->json(['tenant' => $provisioning->retry($tenant)], 202);
    }
}
