<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_usages', function (Blueprint $table): void {
            $table->id();
            $table->char('uid', 32)->unique();
            $table->foreignId('appointment_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('room_id')->constrained()->restrictOnDelete();
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            $table->string('status', 16)->default('in_use');
            $table->timestamps();
            $table->index(['room_id', 'status', 'started_at'], 'ru_room_status_start_idx');
        });

        DB::table('appointment_room_reservations')->where('status', 'in_use')->orderBy('id')->chunkById(200, function ($reservations): void {
            foreach ($reservations as $reservation) {
                DB::table('room_usages')->insert([
                    'uid' => bin2hex(random_bytes(16)),
                    'appointment_id' => $reservation->appointment_id,
                    'room_id' => $reservation->room_id,
                    'started_at' => $reservation->actual_started_at ?: $reservation->starts_at,
                    'ended_at' => null,
                    'status' => 'in_use',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_usages');
    }
};
