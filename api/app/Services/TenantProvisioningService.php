<?php

namespace App\Services;

use App\Jobs\ProvisionTenant;
use App\Models\Tenant;
use Throwable;

class TenantProvisioningService
{
    public function create(string $name, string $slug, string $masterName, string $masterEmail): Tenant
    {
        $tenant = Tenant::create([
            'name' => $name,
            'slug' => $slug,
            'database_name' => $this->databaseName($slug),
            'database_username' => null,
            'database_password' => null,
            'is_active' => false,
            'status' => 'provisioning',
            'provisioning_master_name' => $masterName,
            'provisioning_master_email' => $masterEmail,
            'invitation_dispatched' => false,
        ]);

        $this->dispatch($tenant);

        return $tenant->fresh();
    }

    public function retry(Tenant $tenant): Tenant
    {
        $tenant->forceFill([
            'is_active' => false,
            'status' => 'provisioning',
            'provisioning_error' => null,
            'invitation_dispatched' => false,
        ])->save();

        $this->dispatch($tenant);

        return $tenant->fresh();
    }

    private function dispatch(Tenant $tenant): void
    {
        try {
            ProvisionTenant::dispatch($tenant->id);
        } catch (Throwable $exception) {
            $tenant->forceFill([
                'is_active' => false,
                'status' => 'failed',
                'provisioning_error' => 'Não foi possível adicionar a tarefa à fila.',
            ])->save();

            report($exception);
            throw $exception;
        }
    }

    private function databaseName(string $slug): string
    {
        return 'tenant_'.substr(str_replace('-', '_', $slug), 0, 44).'_'.substr(hash('sha256', $slug), 0, 12);
    }
}
