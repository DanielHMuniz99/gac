<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\TenantAppearance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;

class TenantAppearanceController extends Controller
{
    public static function data(?Tenant $tenant): array
    {
        $appearance = $tenant ? TenantAppearance::query()->find($tenant->id) : null;

        return [
            'browser_title' => $appearance?->browser_title,
            'primary_color' => $appearance?->primary_color,
            'login_message' => $appearance?->login_message,
            'logo_url' => $appearance?->logo_data ? '/api/tenant/logo' : null,
        ];
    }

    public function update(Request $request): JsonResponse
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless($tenant instanceof Tenant, 404);

        $data = $request->validate([
            'browser_title' => ['nullable', 'string', 'max:100'],
            'primary_color' => ['nullable', 'string', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
            'login_message' => ['nullable', 'string', 'max:255'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'remove_logo' => ['nullable', 'boolean'],
        ]);

        $appearance = TenantAppearance::query()->firstOrNew(['tenant_id' => $tenant->id]);
        $appearance->fill([
            'browser_title' => $data['browser_title'] ?? null,
            'primary_color' => $data['primary_color'] ?? null,
            'login_message' => $data['login_message'] ?? null,
        ]);

        if ($request->hasFile('logo')) {
            $file = $request->file('logo');
            $contents = file_get_contents($file->getRealPath());
            if ($contents === false) {
                throw new RuntimeException('Não foi possível ler a imagem enviada.');
            }
            $appearance->logo_data = base64_encode($contents);
            $appearance->logo_mime = $file->getMimeType();
        } elseif ($request->boolean('remove_logo')) {
            $appearance->logo_data = null;
            $appearance->logo_mime = null;
        }

        $appearance->save();

        return response()->json(['appearance' => self::data($tenant)])->header('Cache-Control', 'no-store');
    }

    public function logo(Request $request): Response
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless($tenant instanceof Tenant, 404);
        $appearance = TenantAppearance::query()->find($tenant->id);
        abort_unless($appearance && $appearance->logo_data && $appearance->logo_mime, 404);

        $contents = base64_decode($appearance->logo_data, true);
        if ($contents === false) {
            throw new RuntimeException('Não foi possível ler a logo da empresa.');
        }

        return response($contents, 200, [
            'Content-Type' => $appearance->logo_mime,
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
