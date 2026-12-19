<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\TenantInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class TenantMasterSetup
{
    public function usesLocalPassword(): bool
    {
        return app()->environment('local') && filled(config('tenancy.local_master_password'));
    }

    public function prepare(Tenant $tenant): bool
    {
        $localPassword = $this->usesLocalPassword() ? config('tenancy.local_master_password') : null;
        $master = User::query()->where('email', $tenant->provisioning_master_email)->first();

        if ($master && $master->role !== 'master') {
            throw new RuntimeException('O e-mail informado já pertence a um usuário que não é master.');
        }

        if ($master && $localPassword !== null) {
            if ($master->must_change_password) {
                DB::transaction(function () use ($master, $localPassword): void {
                    $invitations = TenantInvitation::query()
                        ->where('email', $master->email)
                        ->whereNull('used_at');
                    $invitation = (clone $invitations)->lockForUpdate()->first();
                    $lockedMaster = User::query()->lockForUpdate()->findOrFail($master->id);

                    if (! $lockedMaster->must_change_password || ! $invitation) {
                        throw new RuntimeException('O usuário master já existe; sua senha não foi alterada.');
                    }

                    $lockedMaster->password = $localPassword;
                    $lockedMaster->must_change_password = false;
                    $lockedMaster->save();
                    $invitations->update(['used_at' => now()]);
                });
            } elseif (! Hash::check($localPassword, $master->password)) {
                throw new RuntimeException('O usuário master já existe; sua senha não foi alterada.');
            }
        }

        if (! $master) {
            $master = new User([
                'name' => $tenant->provisioning_master_name,
                'email' => $tenant->provisioning_master_email,
                'password' => $localPassword ?? Str::random(48),
            ]);
            $master->role = 'master';
            $master->must_change_password = $localPassword === null;
            $master->save();
        }

        return $localPassword !== null;
    }
}
