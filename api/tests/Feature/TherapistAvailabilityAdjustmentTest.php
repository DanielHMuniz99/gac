<?php

namespace Tests\Feature;

use App\Models\TherapistAvailabilityBlock;
use App\Models\TherapistAvailabilityOpening;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TherapistAvailabilityAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_master_can_add_openings_and_blocks_and_remove_them(): void
    {
        $master = User::factory()->create(['role' => 'master', 'is_active' => true]);
        $therapist = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $this->actingAs($master);
        $date = now()->addDays(2)->toDateString();
        $url = "/api/therapists/{$therapist->uid}";

        $openingResponse = $this->postJson("$url/availability-openings", [
            'starts_on' => $date, 'ends_on' => $date, 'starts_at' => '09:00', 'ends_at' => '12:00', 'slot_minutes' => 60,
        ])->assertCreated();
        $openingUid = $openingResponse->json('opening.uid');

        $blockResponse = $this->postJson("$url/availability-blocks", [
            'starts_at' => now()->addDays(2)->setTime(9, 0)->format('Y-m-d\\TH:i'),
            'ends_at' => now()->addDays(2)->setTime(10, 0)->format('Y-m-d\\TH:i'), 'reason' => 'Ausência',
        ])->assertCreated();
        $blockUid = $blockResponse->json('block.uid');

        $this->getJson("$url/availability-adjustments")->assertOk()->assertJsonCount(1, 'openings')->assertJsonCount(1, 'blocks');
        $this->deleteJson("$url/availability-openings/$openingUid")->assertOk();
        $this->deleteJson("$url/availability-blocks/$blockUid")->assertOk();
        $this->assertDatabaseCount('therapist_availability_openings', 0);
        $this->assertDatabaseCount('therapist_availability_blocks', 0);
    }

    public function test_invalid_or_overlapping_openings_and_blocks_are_rejected(): void
    {
        $master = User::factory()->create(['role' => 'master', 'is_active' => true]);
        $therapist = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $this->actingAs($master);
        $url = "/api/therapists/{$therapist->uid}";
        $date = now()->addDays(3)->toDateString();
        $opening = ['starts_on' => $date, 'ends_on' => $date, 'starts_at' => '09:00', 'ends_at' => '11:00', 'slot_minutes' => 60];
        $this->postJson("$url/availability-openings", $opening)->assertCreated();
        $this->postJson("$url/availability-openings", [...$opening, 'starts_at' => '10:00', 'ends_at' => '12:00'])->assertUnprocessable();
        $this->postJson("$url/availability-openings", [...$opening, 'slot_minutes' => 45])->assertUnprocessable();

        $start = now()->addDays(4)->setTime(9, 0);
        $block = ['starts_at' => $start->format('Y-m-d\\TH:i'), 'ends_at' => $start->copy()->addHour()->format('Y-m-d\\TH:i')];
        $this->postJson("$url/availability-blocks", $block)->assertCreated();
        $this->postJson("$url/availability-blocks", [...$block, 'starts_at' => $start->copy()->addMinutes(30)->format('Y-m-d\\TH:i')])->assertUnprocessable();
        $this->assertSame(1, TherapistAvailabilityOpening::count());
        $this->assertSame(1, TherapistAvailabilityBlock::count());
    }

    public function test_only_master_can_manage_adjustments(): void
    {
        $therapist = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $url = "/api/therapists/{$therapist->uid}/availability-adjustments";
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'therapist', 'is_active' => true]));
        $this->getJson($url)->assertForbidden();
    }
}
