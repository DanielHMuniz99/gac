<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\TenantInvitation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TenantInvitationController extends Controller
{
    public function accept(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'token' => ['required', 'regex:/\A[a-f0-9]{64}\z/'],
            'password' => ['required', 'string', 'min:12', 'max:72', 'confirmed'],
        ]);
        $email = strtolower(trim($data['email']));
        $tokenHash = hash('sha256', $data['token']);
        $invitation = TenantInvitation::query()
            ->where('email', $email)
            ->where('token_hash', $tokenHash)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();

        if (! $invitation) {
            throw ValidationException::withMessages([
                'token' => 'O convite é inválido, expirou ou já foi utilizado.',
            ]);
        }

        $user = User::query()->where('email', $email)->where('role', 'master')->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'email' => 'Não foi possível localizar o usuário master convidado.',
            ]);
        }

        DB::transaction(function () use ($data, $invitation, $tokenHash, $user): void {
            $claimed = TenantInvitation::query()
                ->whereKey($invitation->id)
                ->where('token_hash', $tokenHash)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->update(['used_at' => now()]);

            if ($claimed !== 1) {
                throw ValidationException::withMessages([
                    'token' => 'O convite é inválido, expirou ou já foi utilizado.',
                ]);
            }

            $user->password = $data['password'];
            $user->must_change_password = false;
            $user->save();
        });

        $tenant = $request->attributes->get('tenant');
        if ($tenant instanceof Tenant) {
            $tenant->forceFill([
                'provisioning_master_name' => null,
                'provisioning_master_email' => null,
            ])->save();
        }

        return response()->json(['message' => 'Senha definida. Já é possível entrar na empresa.']);
    }
}
