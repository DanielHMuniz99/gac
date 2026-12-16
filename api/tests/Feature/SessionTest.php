<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_user_can_log_in_check_session_and_log_out(): void
    {
        $user = User::factory()->create();

        $this->getJson('/api/session')->assertOk()->assertJson(['user' => null]);
        $this->getJson('/api/csrf-token')->assertOk()->assertJsonStructure(['token']);
        $this->postJson('/api/session', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()->assertJsonPath('user.id', $user->id)->assertJsonMissingPath('user.password');
        $this->getJson('/api/session')->assertOk()->assertJsonPath('user.id', $user->id);
        $this->deleteJson('/api/session')->assertOk();
        $this->getJson('/api/session')->assertOk()->assertJson(['user' => null]);
    }

    public function test_invalid_credentials_and_inactive_users_cannot_log_in(): void
    {
        $user = User::factory()->create();
        $inactive = User::factory()->create(['is_active' => false]);

        $this->postJson('/api/session', ['email' => $user->email, 'password' => 'wrong'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/session', ['email' => $inactive->email, 'password' => 'password'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertGuest();
    }

    public function test_deactivated_user_loses_existing_session(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $user->forceFill(['is_active' => false])->save();

        $this->getJson('/api/session')->assertOk()->assertJson(['user' => null]);
        $this->assertGuest();
    }

    public function test_login_validates_input_and_limits_attempts(): void
    {
        $this->postJson('/api/session', [])->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);

        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/session', ['email' => 'missing@example.com', 'password' => 'wrong'])
                ->assertUnprocessable();
        }

        $this->postJson('/api/session', ['email' => 'missing@example.com', 'password' => 'wrong'])
            ->assertTooManyRequests();
    }

    public function test_migration_preserves_existing_sessions_on_migrate_and_rollback(): void
    {
        DB::table('sessions')->insert([
            'id' => 'existing-session',
            'payload' => 'existing-payload',
            'last_activity' => time(),
        ]);
        $migration = require database_path('migrations/2026_11_27_000004_create_sessions_table.php');

        $migration->up();
        $migration->down();

        $this->assertTrue(Schema::hasTable('sessions'));
        $this->assertDatabaseHas('sessions', ['id' => 'existing-session', 'payload' => 'existing-payload']);
    }

    public function test_migration_reports_an_incompatible_existing_sessions_table(): void
    {
        Schema::drop('sessions');
        Schema::create('sessions', function ($table): void {
            $table->string('id')->primary();
        });
        $migration = require database_path('migrations/2026_11_27_000004_create_sessions_table.php');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('A tabela sessions existente não possui as colunas esperadas pelo Laravel.');

        $migration->up();
    }
}
