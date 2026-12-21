<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('therapist_availability_openings')) {
            Schema::create('therapist_availability_openings', function (Blueprint $table): void {
                $table->id();
                $table->char('uid', 32)->unique();
                $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
                $table->date('starts_on');
                $table->date('ends_on');
                $table->time('starts_at');
                $table->time('ends_at');
                $table->unsignedSmallInteger('slot_minutes');
                $table->timestamps();
            });
        }
        if (! Schema::hasIndex('therapist_availability_openings', 'ta_openings_period_idx')) {
            Schema::table('therapist_availability_openings', function (Blueprint $table): void {
                $table->index(['therapist_id', 'starts_on', 'ends_on'], 'ta_openings_period_idx');
            });
        }

        if (! Schema::hasTable('therapist_availability_blocks')) {
            Schema::create('therapist_availability_blocks', function (Blueprint $table): void {
                $table->id();
                $table->char('uid', 32)->unique();
                $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
                $table->dateTime('starts_at');
                $table->dateTime('ends_at');
                $table->string('reason', 255)->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasIndex('therapist_availability_blocks', 'ta_blocks_period_idx')) {
            Schema::table('therapist_availability_blocks', function (Blueprint $table): void {
                $table->index(['therapist_id', 'starts_at', 'ends_at'], 'ta_blocks_period_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('therapist_availability_blocks');
        Schema::dropIfExists('therapist_availability_openings');
    }
};
