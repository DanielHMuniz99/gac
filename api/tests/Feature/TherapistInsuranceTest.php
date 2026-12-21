<?php

namespace Tests\Feature;

use App\Models\Insurance;
use App\Models\TherapistInsurance;
use App\Models\TherapistInsuranceAvailability;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TherapistInsuranceTest extends TestCase
{
    use RefreshDatabase;

    public function test_master_can_link_insurances_with_optional_weekly_time_ranges(): void
    {
        $master = User::factory()->create(['role' => 'master', 'is_active' => true]);
        $therapist = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $insurance = Insurance::create(['name' => 'Plano A']);
        $withoutRules = Insurance::create(['name' => 'Plano B']);
        $this->actingAs($master);
        $url = "/api/therapists/{$therapist->uid}/insurances";

        $this->putJson($url, ['assignments' => [
            ['insurance_uid' => $insurance->uid, 'availability' => [
                ['day_of_week' => 1, 'starts_at' => '09:00', 'ends_at' => '12:00'],
                ['day_of_week' => 3, 'starts_at' => '13:00', 'ends_at' => '17:00'],
            ], 'free_return' => true, 'return_days' => 30, 'return_availability' => [
                ['day_of_week' => 4, 'specific_date' => null, 'starts_at' => '14:00', 'ends_at' => '16:00', 'is_active' => true],
            ]],
            ['insurance_uid' => $withoutRules->uid, 'availability' => [], 'free_return' => false, 'return_days' => null, 'return_availability' => []],
        ]])->assertOk()->assertJsonCount(2, 'assignments')
            ->assertJsonCount(2, 'assignments.0.availability')
            ->assertJsonPath('assignments.0.free_return', true)
            ->assertJsonPath('assignments.0.return_days', 30)
            ->assertJsonCount(1, 'assignments.0.return_availability')
            ->assertJsonCount(0, 'assignments.1.availability');

        $link = TherapistInsurance::where('therapist_id', $therapist->id)->where('insurance_id', $insurance->id)->firstOrFail();
        $this->assertSame(2, TherapistInsuranceAvailability::where('therapist_insurance_id', $link->id)->count());

        $this->putJson($url, ['assignments' => []])->assertOk()->assertJsonCount(0, 'assignments');
        $this->assertDatabaseCount('therapist_insurances', 0);
        $this->assertDatabaseCount('therapist_insurance_availabilities', 0);
    }

    public function test_overlapping_ranges_and_inactive_insurances_are_rejected_without_replacing_saved_links(): void
    {
        $master = User::factory()->create(['role' => 'master', 'is_active' => true]);
        $therapist = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $insurance = Insurance::create(['name' => 'Plano A']);
        $inactive = Insurance::create(['name' => 'Plano B']);
        $inactive->is_active = false;
        $inactive->save();
        $this->actingAs($master);
        $url = "/api/therapists/{$therapist->uid}/insurances";
        $payload = ['assignments' => [['insurance_uid' => $insurance->uid, 'availability' => [], 'free_return' => false, 'return_days' => null, 'return_availability' => []]]];
        $this->putJson($url, $payload)->assertOk();

        $this->putJson($url, ['assignments' => [['insurance_uid' => $insurance->uid, 'availability' => [
            ['day_of_week' => 2, 'starts_at' => '09:00', 'ends_at' => '12:00'],
            ['day_of_week' => 2, 'starts_at' => '11:30', 'ends_at' => '14:00'],
        ], 'free_return' => false, 'return_days' => null, 'return_availability' => []]]])->assertUnprocessable();
        $this->putJson($url, ['assignments' => [['insurance_uid' => $inactive->uid, 'availability' => [], 'free_return' => false, 'return_days' => null, 'return_availability' => []]]])->assertUnprocessable();
        $this->assertSame(1, TherapistInsurance::count());
    }

    public function test_only_masters_can_read_and_update_therapist_insurances(): void
    {
        $therapist = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $url = "/api/therapists/{$therapist->uid}/insurances";
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'therapist', 'is_active' => true]));
        $this->getJson($url)->assertForbidden();
        $this->putJson($url, ['assignments' => []])->assertForbidden();
    }
}
