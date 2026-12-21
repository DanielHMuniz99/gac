<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table): void {
            $table->boolean('is_shared')->default(false);
        });

        Schema::table('appointment_room_reservations', function (Blueprint $table): void {
            $table->dateTime('actual_started_at')->nullable();
            $table->dateTime('actual_ended_at')->nullable();
        });

        Schema::create('therapist_room_modes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('mode', 16);
            $table->timestamps();
        });

        Schema::create('room_blocks', function (Blueprint $table): void {
            $table->id();
            $table->char('uid', 32)->unique();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('reason', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['room_id', 'is_active', 'starts_at', 'ends_at'], 'room_blocks_active_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_blocks');
        Schema::dropIfExists('therapist_room_modes');
        Schema::table('appointment_room_reservations', function (Blueprint $table): void {
            $table->dropColumn(['actual_started_at', 'actual_ended_at']);
        });
        Schema::table('rooms', function (Blueprint $table): void {
            $table->dropColumn('is_shared');
        });
    }
};
