<?php

namespace Tests\Feature;

use App\Mail\TenantMasterInvitation;
use App\Models\TenantInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantInvitationTest extends TestCase
{
    use RefreshDatabase;

    public function test_invitation_uses_the_tenant_name_in_its_subject_and_body(): void
    {
        $mail = new TenantMasterInvitation('Pessoa', 'https://example.test', 'Clínica Exemplo');

        $mail->assertHasSubject('Convite para acessar Clínica Exemplo');
        $mail->assertSeeInHtml('Clínica Exemplo');
    }

    public function test_invitation_can_be_used_once_to_set_the_master_password(): void
    {
        $user = User::factory()->create([
            'email' => 'master@example.test',
            'password' => 'temporary-password',
        ]);
        $user->role = 'master';
        $user->must_change_password = true;
        $user->save();
        $token = bin2hex(random_bytes(32));

        TenantInvitation::create([
            'email' => $user->email,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDay(),
        ]);

        $this->postJson('/api/invitation/accept', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ])->assertOk();

        $this->assertTrue(password_verify('new-secure-password', $user->fresh()->password));
        $this->assertFalse($user->fresh()->must_change_password);

        $this->postJson('/api/invitation/accept', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'another-secure-password',
            'password_confirmation' => 'another-secure-password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['token']);
    }

    public function test_expired_invitation_cannot_set_a_password(): void
    {
        $user = User::factory()->create(['email' => 'master@example.test']);
        $user->role = 'master';
        $user->save();
        $token = bin2hex(random_bytes(32));

        TenantInvitation::create([
            'email' => $user->email,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->subSecond(),
        ]);

        $this->postJson('/api/invitation/accept', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['token']);
    }
}
