<?php

namespace App\Jobs;

use App\Mail\TenantMasterInvitation;
use App\Models\Tenant;
use App\Models\TenantInvitation;
use App\Services\TenantDatabaseManager;
use App\Services\TenantMasterSetup;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ProvisionTenant implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(public int $tenantId)
    {
        $this->onConnection(config('queue.tenant_provisioning_connection'));
        $this->onQueue('tenant-provisioning');
    }

    public function handle(TenantDatabaseManager $databaseManager, TenantMasterSetup $masterSetup): void
    {
        $tenant = Tenant::query()->findOrFail($this->tenantId);

        if ($tenant->status === 'active' && $tenant->invitation_dispatched) {
            return;
        }

        if ($tenant->status === 'active' && blank($tenant->provisioning_master_email)) {
            $tenant->forceFill(['invitation_dispatched' => true])->save();

            return;
        }

        $tenant->forceFill([
            'is_active' => false,
            'status' => 'provisioning',
            'provisioning_error' => null,
        ])->save();

        $provisioner = DB::connection(config('tenancy.provisioner_connection'));
        $pdo = $provisioner->getPdo();
        $database = $this->quoteIdentifier($tenant->database_name);
        $username = $tenant->database_username ?: 't_'.Str::lower(Str::random(24));
        $password = $tenant->database_password ?: Str::random(48);
        $account = $pdo->quote($username).'@'.$pdo->quote('%');
        $quotedPassword = $pdo->quote($password);
        $runtimeConnection = config('tenancy.runtime_connection');
        $previousConnection = DB::getDefaultConnection();

        try {
            $tenant->forceFill([
                'database_username' => $username,
                'database_password' => $password,
            ])->save();

            $provisioner->statement("CREATE DATABASE IF NOT EXISTS {$database} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $provisioner->unprepared("CREATE USER IF NOT EXISTS {$account} IDENTIFIED BY {$quotedPassword}");
            $provisioner->unprepared("ALTER USER {$account} IDENTIFIED BY {$quotedPassword}");
            $provisioner->unprepared("GRANT ALL PRIVILEGES ON {$database}.* TO {$account}");

            $databaseManager->connect($tenant);

            if (Artisan::call('migrate', ['--database' => $runtimeConnection, '--force' => true]) !== 0) {
                throw new RuntimeException('As migrações do banco da empresa falharam.');
            }

            if (Artisan::call('form-templates:import') !== 0) {
                throw new RuntimeException('A importação dos formulários padrão falhou.');
            }

            if ($masterSetup->prepare($tenant)) {
                $tenant->forceFill([
                    'is_active' => true,
                    'status' => 'active',
                    'provisioning_error' => null,
                    'invitation_dispatched' => true,
                    'provisioning_master_name' => null,
                    'provisioning_master_email' => null,
                ])->save();

                return;
            }

            $token = bin2hex(random_bytes(32));
            TenantInvitation::query()
                ->where('email', $tenant->provisioning_master_email)
                ->whereNull('used_at')
                ->update(['used_at' => now()]);

            TenantInvitation::create([
                'email' => $tenant->provisioning_master_email,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays(7),
            ]);

            $tenant->forceFill([
                'is_active' => true,
                'status' => 'active',
                'provisioning_error' => null,
                'invitation_dispatched' => false,
            ])->save();

            Mail::to($tenant->provisioning_master_email)->queue(
                new TenantMasterInvitation(
                    name: $tenant->provisioning_master_name,
                    url: $this->invitationUrl($tenant, $token),
                    tenantName: $tenant->name,
                ),
            );

            $tenant->forceFill(['invitation_dispatched' => true])->save();
        } catch (Throwable $exception) {
            $tenant->forceFill([
                'is_active' => false,
                'status' => 'failed',
                'provisioning_error' => 'Falha ao preparar o banco ou enviar o convite. Consulte os logs do worker.',
                'invitation_dispatched' => false,
            ])->save();
            report($exception);

            throw $exception;
        } finally {
            DB::setDefaultConnection($previousConnection);
            DB::purge($runtimeConnection);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $tenant = Tenant::query()->find($this->tenantId);

        if ($tenant) {
            $tenant->forceFill([
                'is_active' => false,
                'status' => 'failed',
                'provisioning_error' => 'Falha ao preparar o banco ou enviar o convite. Consulte os logs do worker.',
                'invitation_dispatched' => false,
            ])->save();
        }

        if ($exception) {
            report($exception);
        }
    }

    private function invitationUrl(Tenant $tenant, string $token): string
    {
        return strtr((string) config('tenancy.invitation_url'), [
            '{tenant}' => $tenant->slug,
            '{root_domain}' => config('tenancy.root_domain'),
            '{token}' => $token,
        ]);
    }

    private function quoteIdentifier(string $identifier): string
    {
        if (preg_match('/\A[a-zA-Z0-9_]+\z/', $identifier) !== 1) {
            throw new RuntimeException('Nome inválido para o banco da empresa.');
        }

        return '`'.$identifier.'`';
    }
}
