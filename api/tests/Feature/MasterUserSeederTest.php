<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\MasterUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class MasterUserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_master_and_can_be_run_again(): void
    {
        config(['seeding.master_password' => 'local-test-password']);

        $this->artisan('db:seed', ['--class' => MasterUserSeeder::class])->assertSuccessful();
        $this->artisan('db:seed', ['--class' => MasterUserSeeder::class])->assertSuccessful();

        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $this->assertSame('master', $user->role);
        $this->assertTrue(Hash::check('local-test-password', $user->password));
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('tenants', 0);
        $this->assertDatabaseCount('tenant_user', 0);
        $this->postJson('/api/session', ['email' => $user->email, 'password' => 'local-test-password'])
            ->assertOk()->assertJsonPath('user.id', $user->id);
    }

    public function test_it_does_not_promote_or_change_an_existing_user(): void
    {
        config(['seeding.master_password' => 'local-test-password']);
        $user = User::factory()->create(['email' => 'admin@example.com']);

        try {
            $this->artisan('db:seed', ['--class' => MasterUserSeeder::class])->run();
            $this->fail('O seeder deveria rejeitar um e-mail existente.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('já pertence a outro usuário', $exception->getMessage());
        }

        $this->assertDatabaseCount('tenants', 0);
        $this->assertDatabaseCount('tenant_user', 0);
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_it_refuses_to_run_outside_local_or_testing(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['seeding.master_password' => 'local-test-password']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('permitido apenas em ambientes local e de teste');
        $this->artisan('db:seed', ['--class' => MasterUserSeeder::class, '--force' => true])->run();
    }
}
