<?php

namespace Tests\Feature;

use App\Mail\WelcomeTherapist;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TherapistTest extends TestCase
{
    use RefreshDatabase;

    public function test_master_can_create_and_list_therapists_without_exposing_passwords(): void
    {
        $master = User::factory()->create(['role' => 'master', 'is_active' => true]);
        $this->actingAs($master);

        $response = $this->postJson('/api/therapists', [
            'name' => 'Terapeuta',
            'cpf' => '52998224725',
            'cellphone' => '11999999999',
            'birth_date' => '1990-04-20',
            'email' => 'therapist@example.com',
            'password' => 'test-password',
            'role' => 'therapist',
        ])->assertCreated()->assertJsonMissingPath('therapist.password');

        $therapist = User::where('uid', $response->json('therapist.uid'))->firstOrFail();
        $this->assertSame('therapist', $therapist->role);
        $this->assertSame('52998224725', $therapist->cpf);
        $this->assertSame('11999999999', $therapist->cellphone);
        $this->assertSame('1990-04-20', $therapist->birth_date->format('Y-m-d'));
        $this->assertTrue($therapist->must_change_password);
        $this->assertTrue(Hash::check('test-password', $therapist->password));
        $this->postJson('/api/therapists', [
            'name' => 'Duplicado', 'cpf' => '529.982.247-25', 'cellphone' => '(11) 99999-9999',
            'birth_date' => '1991-04-20', 'email' => 'duplicate@example.com',
            'password' => 'test-password', 'role' => 'therapist',
        ])->assertUnprocessable()->assertJsonValidationErrors('cpf');
        $this->getJson('/api/therapists')->assertOk()
            ->assertJsonCount(2, 'therapists')
            ->assertJsonMissingPath('therapists.0.id')
            ->assertJsonMissingPath('therapists.0.password');
    }

    public function test_creating_therapist_queues_welcome_email_on_rabbitmq_without_password(): void
    {
        config(['queue.welcome_mail_connection' => 'rabbitmq']);
        Mail::fake();
        $this->actingAs(User::factory()->create(['role' => 'master', 'is_active' => true]));

        $this->postJson('/api/therapists', [
            'name' => 'Terapeuta',
            'cpf' => '52998224725',
            'cellphone' => '11999999999',
            'birth_date' => '1990-04-20',
            'email' => 'therapist@example.com',
            'password' => 'test-password',
            'role' => 'therapist',
        ])->assertCreated();

        Mail::assertQueued(WelcomeTherapist::class, function (WelcomeTherapist $mail) {
            return $mail->hasTo('therapist@example.com')
                && $mail->connection === 'rabbitmq'
                && ! str_contains(serialize($mail), 'test-password');
        });
    }

    public function test_master_views_therapist_by_hex_uid_only(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'master', 'is_active' => true]));
        $therapist = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $master = User::factory()->create(['role' => 'master', 'is_active' => true]);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $therapist->uid);
        $this->getJson("/api/therapists/{$therapist->uid}")->assertOk()
            ->assertJsonPath('therapist.email', $therapist->email)
            ->assertJsonMissingPath('therapist.id')
            ->assertJsonMissingPath('therapist.password');
        $this->getJson("/api/therapists/{$therapist->id}")->assertNotFound();
        $this->getJson("/api/therapists/{$master->uid}")->assertOk()->assertJsonPath('therapist.role', 'master');
    }

    public function test_therapists_and_guests_cannot_list_or_create_users(): void
    {
        $this->getJson('/api/therapists')->assertUnauthorized();
        $this->postJson('/api/therapists', [])->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'therapist', 'is_active' => true]));
        $this->getJson('/api/therapists')->assertForbidden();
        $this->getJson('/api/therapists/'.str_repeat('a', 32))->assertForbidden();
        $this->postJson('/api/therapists', [])->assertForbidden();
    }

    public function test_inactive_master_cannot_access_therapists(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'master', 'is_active' => false]));
        $this->getJson('/api/therapists')->assertUnauthorized();
        $this->assertGuest();
    }

    public function test_creation_validates_credentials_and_unique_email(): void
    {
        $master = User::factory()->create(['role' => 'master', 'is_active' => true]);
        $this->actingAs($master);
        $this->postJson('/api/therapists', [
            'name' => '',
            'cpf' => '11111111111',
            'cellphone' => '123',
            'birth_date' => now()->addDay()->toDateString(),
            'email' => $master->email,
            'password' => 'short',
            'role' => 'invalid',
        ])->assertUnprocessable()->assertJsonValidationErrors(['name', 'cpf', 'cellphone', 'birth_date', 'email', 'password', 'role']);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_master_can_create_an_administrator_user_with_first_login_password_change(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->create(['role' => 'master', 'is_active' => true]));

        $response = $this->postJson('/api/therapists', [
            'name' => 'Administradora', 'cpf' => '52998224725', 'cellphone' => '11999999999',
            'birth_date' => '1990-04-20', 'email' => 'admin-user@example.com',
            'password' => 'temporary-pass', 'role' => 'master',
        ])->assertCreated()->assertJsonPath('therapist.role', 'master')
            ->assertJsonPath('therapist.must_change_password', true);

        $user = User::where('uid', $response->json('therapist.uid'))->firstOrFail();
        $this->assertSame('master', $user->role);
        $this->assertTrue($user->must_change_password);
    }
}
