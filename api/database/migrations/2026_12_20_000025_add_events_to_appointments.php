<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->foreignId('patient_id')->nullable()->change();
            $table->foreignId('therapist_id')->nullable()->change();
            $table->foreignId('service_id')->nullable()->change();
            $table->string('event_title', 180)->nullable();
            $table->string('visibility', 16)->default('public');
        });

        Schema::create('appointment_participants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('appointment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
            $table->unique(['appointment_id', 'therapist_id'], 'ap_participant_unique');
            $table->index(['therapist_id', 'appointment_id'], 'ap_participant_therapist_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_participants');
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropColumn(['event_title', 'visibility']);
            $table->foreignId('patient_id')->nullable(false)->change();
            $table->foreignId('therapist_id')->nullable(false)->change();
            $table->foreignId('service_id')->nullable(false)->change();
        });
    }
};
