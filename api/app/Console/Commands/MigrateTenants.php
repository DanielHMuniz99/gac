<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\TenantDatabaseManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Throwable;

class MigrateTenants extends Command
{
    protected $signature = 'tenants:migrate {slug? : Migra apenas a empresa com este slug}';

    protected $description = 'Executa as migrações pendentes nos bancos das empresas ativas.';

    public function handle(TenantDatabaseManager $databaseManager): int
    {
        $query = Tenant::query()->where('is_active', true)->orderBy('slug');
        if ($slug = $this->argument('slug')) {
            $query->where('slug', $slug);
        }
        $tenants = $query->get();

        if ($tenants->isEmpty()) {
            $this->error($this->argument('slug')
                ? 'Nenhuma empresa ativa encontrada com esse slug.'
                : 'Nenhuma empresa ativa encontrada.');

            return self::FAILURE;
        }

        $previousConnection = DB::getDefaultConnection();
        $runtimeConnection = config('tenancy.runtime_connection');
        $failed = false;

        try {
            foreach ($tenants as $tenant) {
                $this->line("Migrando {$tenant->slug} ({$tenant->database_name})...");
                try {
                    $databaseManager->connect($tenant);
                    $exitCode = Artisan::call('migrate', [
                        '--database' => $runtimeConnection,
                        '--force' => true,
                    ]);
                    $output = trim(Artisan::output());
                    if ($output !== '') {
                        $this->line($output);
                    }
                    if ($exitCode !== self::SUCCESS) {
                        $failed = true;
                        $this->error("As migrações falharam para {$tenant->slug}.");
                    }
                } catch (Throwable $exception) {
                    $failed = true;
                    $this->error("Falha ao migrar {$tenant->slug}: {$exception->getMessage()}");
                } finally {
                    DB::purge($runtimeConnection);
                }
            }
        } finally {
            DB::setDefaultConnection($previousConnection);
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
