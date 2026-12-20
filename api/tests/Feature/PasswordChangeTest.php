<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_therapist_must_change_password_and_is_blocked_until_then(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'master', 'is_active' => true]));
        $uid = $this->postJson('/api/therapists', [
            'name' => 'Terapeuta', 'cpf' => '52998224725', 'cellphone' => '11999999999',
            'birth_date' => '1990-04-20', 'email' => 't@example.com',
            'password' => 'temporary-pass', 'role' => 'therapist',
        ])->assertCreated()->json('therapist.uid');
        $this->assertTrue(User::where('uid', $uid)->firstOrFail()->must_change_password);

        $pending = User::factory()->create(['role' => 'master', 'must_change_password' => true, 'is_active' => true]);
        $this->actingAs($pending)->getJson('/api/therapists')
            ->assertForbidden()->assertJsonPath('code', 'password_change_required');
        $this->getJson('/api/session')->assertJsonPath('user.must_change_password', true);
    }

    public function test_user_can_set_a_new_password_and_regain_access(): void
    {
        $user = User::factory()->create(['role' => 'master', 'must_change_password' => true, 'is_active' => true]);
        $this->actingAs($user);

        $this->putJson('/api/password', [
            'current_password' => 'password',
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertOk()->assertJsonPath('user.must_change_password', false);

        $user->refresh();
        $this->assertTrue(Hash::check('brand-new-pass', $user->password));
        $this->assertFalse($user->must_change_password);
        $this->getJson('/api/therapists')->assertOk();
    }

    public function test_password_change_validates_input_and_requires_authentication(): void
    {
        $this->putJson('/api/password', [])->assertUnauthorized();
        $user = User::factory()->create(['must_change_password' => true, 'is_active' => true]);
        $this->actingAs($user);

        $this->putJson('/api/password', [
            'current_password' => 'wrong', 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->putJson('/api/password', [
            'current_password' => 'password', 'password' => 'password', 'password_confirmation' => 'password',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->putJson('/api/password', [
            'current_password' => 'password', 'password' => 'brand-new-pass', 'password_confirmation' => 'other',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertTrue($user->fresh()->must_change_password);
    }
}
