<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class UserRoleMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_master_role_is_migrated_to_the_user(): void
    {
        $user = User::factory()->create();
        $tenant = DB::table('tenants')->insertGetId(['name' => 'Exemplo', 'slug' => 'exemplo', 'database_name' => 'exemplo']);
        DB::table('tenant_user')->insert(['tenant_id' => $tenant, 'user_id' => $user->id, 'role' => 'master']);
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('role'));

        $migration = require database_path('migrations/2026_11_27_000005_add_role_to_users_table.php');
        $migration->up();

        $this->assertDatabaseHas('users', ['id' => $user->id, 'role' => 'master']);
        $this->assertDatabaseHas('tenant_user', ['user_id' => $user->id, 'role' => 'master']);
    }

    public function test_conflicting_roles_stop_migration_before_schema_changes(): void
    {
        $user = User::factory()->create();
        foreach (['um', 'dois'] as $name) {
            $tenant = DB::table('tenants')->insertGetId(['name' => $name, 'slug' => $name, 'database_name' => $name]);
            DB::table('tenant_user')->insert(['tenant_id' => $tenant, 'user_id' => $user->id, 'role' => $name === 'um' ? 'master' : 'therapist']);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('role'));

        try {
            $migration = require database_path('migrations/2026_11_27_000005_add_role_to_users_table.php');
            $migration->up();
            $this->fail('A migração deveria rejeitar papéis conflitantes.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('papéis conflitantes', $exception->getMessage());
        }
        $this->assertFalse(Schema::hasColumn('users', 'role'));
    }
}
