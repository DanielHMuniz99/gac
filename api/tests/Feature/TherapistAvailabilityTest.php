<?php

namespace Tests\Feature;

use App\Models\TherapistAvailability;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TherapistAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_master_can_replace_and_read_weekly_availability_with_multiple_ranges_per_day(): void
    {
        $master = User::factory()->create(['role' => 'master', 'is_active' => true]);
        $therapist = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $this->actingAs($master);

        $this->putJson("/api/therapists/{$therapist->uid}/availability", ['availability' => [
            ['day_of_week' => 1, 'starts_at' => '08:00', 'ends_at' => '12:00'],
            ['day_of_week' => 1, 'starts_at' => '13:00', 'ends_at' => '17:00'],
            ['day_of_week' => 2, 'starts_at' => '10:00', 'ends_at' => '17:00'],
        ]])->assertOk()->assertJsonCount(3, 'availability')
            ->assertJsonPath('availability.0.starts_at', '08:00')
            ->assertJsonPath('availability.1.starts_at', '13:00');

        $this->getJson("/api/therapists/{$therapist->uid}/availability")->assertOk()
            ->assertJsonCount(3, 'availability');

        $this->putJson("/api/therapists/{$therapist->uid}/availability", ['availability' => [
            ['day_of_week' => 3, 'starts_at' => '09:00', 'ends_at' => '12:00'],
        ]])->assertOk()->assertJsonCount(1, 'availability');
        $this->assertSame(1, TherapistAvailability::where('therapist_id', $therapist->id)->count());
    }

    public function test_overlapping_and_invalid_ranges_are_rejected_without_changing_saved_availability(): void
    {
        $master = User::factory()->create(['role' => 'master', 'is_active' => true]);
        $therapist = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $this->actingAs($master);
        $url = "/api/therapists/{$therapist->uid}/availability";
        $this->putJson($url, ['availability' => [
            ['day_of_week' => 1, 'starts_at' => '08:00', 'ends_at' => '12:00'],
        ]])->assertOk();

        $this->putJson($url, ['availability' => [
            ['day_of_week' => 1, 'starts_at' => '08:00', 'ends_at' => '12:00'],
            ['day_of_week' => 1, 'starts_at' => '11:30', 'ends_at' => '14:00'],
        ]])->assertUnprocessable();
        $this->putJson($url, ['availability' => [
            ['day_of_week' => 7, 'starts_at' => '15:00', 'ends_at' => '14:00'],
        ]])->assertUnprocessable();
        $this->assertSame(1, TherapistAvailability::where('therapist_id', $therapist->id)->count());
    }

    public function test_only_masters_can_read_or_change_availability(): void
    {
        $therapist = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $url = "/api/therapists/{$therapist->uid}/availability";
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'therapist', 'is_active' => true]));
        $this->getJson($url)->assertForbidden();
        $this->putJson($url, ['availability' => []])->assertForbidden();
    }
}
