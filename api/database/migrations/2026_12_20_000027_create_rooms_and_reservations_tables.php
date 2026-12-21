<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table): void {
            $table->id();
            $table->char('uid', 32)->unique();
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['is_active', 'name'], 'rooms_active_name_idx');
        });

        Schema::create('therapist_room_assignments', function (Blueprint $table): void {
            $table->id();
            $table->char('uid', 32)->unique();
            $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('room_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('day_of_week');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['therapist_id', 'day_of_week', 'starts_at'], 'tra_therapist_day_start_idx');
            $table->index(['room_id', 'day_of_week', 'starts_at'], 'tra_room_day_start_idx');
        });

        Schema::create('appointment_room_reservations', function (Blueprint $table): void {
            $table->id();
            $table->char('uid', 32)->unique();
            $table->foreignId('appointment_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('room_id')->constrained()->restrictOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('status', 16)->default('reserved');
            $table->timestamps();
            $table->index(['room_id', 'status', 'starts_at', 'ends_at'], 'arr_room_status_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_room_reservations');
        Schema::dropIfExists('therapist_room_assignments');
        Schema::dropIfExists('rooms');
    }
};
