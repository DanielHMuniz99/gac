<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\TenantProvisioningService;
use Illuminate\Console\Command;

class CreateTenant extends Command
{
    protected $signature = 'tenants:create {name} {slug}';

    protected $description = 'Solicita o provisionamento isolado de uma empresa e envia convite ao primeiro master.';

    public function handle(TenantProvisioningService $provisioning): int
    {
        $name = trim((string) $this->argument('name'));
        $slug = strtolower((string) $this->argument('slug'));

        if ($name === '' || mb_strlen($name) > 255) {
            $this->error('Informe o nome da empresa (até 255 caracteres).');

            return self::INVALID;
        }

        if ($slug === 'admin' || preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/', $slug) !== 1) {
            $this->error('O slug deve ser um rótulo DNS válido com até 63 caracteres e diferente de "admin".');

            return self::INVALID;
        }

        if (Tenant::query()->where('slug', $slug)->exists()) {
            $this->error("O subdomínio {$slug} já está cadastrado.");

            return self::FAILURE;
        }

        $email = strtolower(trim((string) $this->ask('E-mail do primeiro usuário master')));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 255) {
            $this->error('Informe um endereço de e-mail válido com até 255 caracteres.');

            return self::INVALID;
        }

        $masterName = trim((string) $this->ask('Nome do primeiro usuário master'));
        if ($masterName === '' || mb_strlen($masterName) > 255) {
            $this->error('Informe o nome do usuário master (até 255 caracteres).');

            return self::INVALID;
        }

        $provisioning->create($name, $slug, $masterName, $email);

        $this->info("Solicitação enviada. O banco e o usuário master {$email} serão preparados em segundo plano.");

        return self::SUCCESS;
    }
}
