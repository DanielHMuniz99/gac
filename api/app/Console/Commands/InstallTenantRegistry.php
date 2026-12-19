<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class InstallTenantRegistry extends Command
{
    protected $signature = 'tenants:install';

    protected $description = 'Prepara o banco central e registra o banco atual como primeiro tenant.';

    public function handle(): int
    {
        $registry = config('database.connections.tenant_registry');

        if (($registry['driver'] ?? null) !== 'mysql') {
            $this->error('O banco central de tenants precisa usar MySQL.');

            return self::FAILURE;
        }

        if (blank($registry['database']) || blank($registry['username']) || blank($registry['password'])) {
            throw new RuntimeException('Configure o nome e as credenciais do banco central de tenants.');
        }

        $firstSlug = config('tenancy.first_slug');
        if ($firstSlug === 'admin' || preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/', $firstSlug) !== 1) {
            throw new RuntimeException('TENANT_FIRST_SLUG precisa ser um subdomínio válido.');
        }

        $provisionerConfig = config('database.connections.'.config('tenancy.provisioner_connection'));
        $hasProvisionerUsername = filled($provisionerConfig['username'] ?? null);
        $hasProvisionerPassword = filled($provisionerConfig['password'] ?? null);

        if ($hasProvisionerUsername !== $hasProvisionerPassword) {
            throw new RuntimeException('Informe usuário e senha da conta de provisionamento juntos.');
        }

        if ($hasProvisionerUsername) {
            $provisioner = DB::connection(config('tenancy.provisioner_connection'));
            $pdo = $provisioner->getPdo();
            $database = $this->quoteIdentifier($registry['database']);
            $username = $pdo->quote($registry['username']).'@'.$pdo->quote('%');
            $password = $pdo->quote($registry['password']);

            $provisioner->statement("CREATE DATABASE IF NOT EXISTS {$database} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $provisioner->unprepared("CREATE USER IF NOT EXISTS {$username} IDENTIFIED BY {$password}");
            $provisioner->unprepared("ALTER USER {$username} IDENTIFIED BY {$password}");
            $provisioner->unprepared("GRANT ALL PRIVILEGES ON {$database}.* TO {$username}");
        }

        DB::purge(config('tenancy.registry_connection'));

        if (Artisan::call('migrate', [
            '--database' => config('tenancy.registry_connection'),
            '--path' => 'database/migrations/tenant_registry',
            '--force' => true,
        ]) !== self::SUCCESS) {
            $this->error(trim(Artisan::output()));

            return self::FAILURE;
        }

        if (Tenant::query()->exists()) {
            $this->info('O banco central já possui tenants; nenhum registro foi alterado.');

            return self::SUCCESS;
        }

        $connection = config('database.connections.mysql');
        if (($connection['driver'] ?? null) !== 'mysql' || blank($connection['database']) || blank($connection['username'])) {
            throw new RuntimeException('Configure DB_CONNECTION=mysql e as credenciais do banco da primeira empresa.');
        }

        Tenant::create([
            'name' => config('tenancy.first_name'),
            'slug' => $firstSlug,
            'database_name' => $connection['database'],
            'database_username' => $connection['username'],
            'database_password' => $connection['password'],
            'is_active' => true,
        ]);

        $this->info(sprintf(
            'Banco atual registrado como primeiro tenant: %s.%s',
            config('tenancy.first_slug'),
            config('tenancy.root_domain'),
        ));

        return self::SUCCESS;
    }

    private function quoteIdentifier(string $identifier): string
    {
        if (preg_match('/\A[a-zA-Z0-9_]+\z/', $identifier) !== 1) {
            throw new RuntimeException('Nome inválido para o banco central.');
        }

        return '`'.$identifier.'`';
    }
}
