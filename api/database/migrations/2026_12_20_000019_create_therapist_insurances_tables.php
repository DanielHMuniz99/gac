<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('therapist_insurances')) {
            Schema::create('therapist_insurances', function (Blueprint $table): void {
                $table->id();
                $table->char('uid', 32)->unique();
                $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('insurance_id')->constrained('insurances')->cascadeOnDelete();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->unique(['therapist_id', 'insurance_id'], 'ther_ins_unique');
            });
        }

        if (! Schema::hasTable('therapist_insurance_availabilities')) {
            Schema::create('therapist_insurance_availabilities', function (Blueprint $table): void {
                $table->id();
                $table->char('uid', 32)->unique();
                $table->unsignedBigInteger('therapist_insurance_id');
                $table->foreign('therapist_insurance_id', 'tia_parent_fk')->references('id')->on('therapist_insurances')->cascadeOnDelete();
                $table->unsignedTinyInteger('day_of_week');
                $table->time('starts_at');
                $table->time('ends_at');
                $table->timestamps();
                $table->index(['therapist_insurance_id', 'day_of_week'], 'ther_ins_avail_day_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('therapist_insurance_availabilities');
        Schema::dropIfExists('therapist_insurances');
    }
};
