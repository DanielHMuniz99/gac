<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('therapist_insurances', function (Blueprint $table): void {
            $table->boolean('free_return')->default(false);
            $table->unsignedSmallInteger('return_days')->nullable();
        });

        Schema::create('therapist_return_availabilities', function (Blueprint $table): void {
            $table->id();
            $table->char('uid', 32)->unique();
            $table->unsignedBigInteger('therapist_insurance_id');
            $table->foreign('therapist_insurance_id', 'tra_parent_fk')->references('id')->on('therapist_insurances')->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week')->nullable();
            $table->date('specific_date')->nullable();
            $table->time('starts_at');
            $table->time('ends_at');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['therapist_insurance_id', 'day_of_week'], 'tra_weekday_idx');
            $table->index(['therapist_insurance_id', 'specific_date'], 'tra_specific_idx');
        });

        Schema::table('appointments', function (Blueprint $table): void {
            $table->string('appointment_type', 20)->default('consultation')->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropColumn('appointment_type');
        });
        Schema::dropIfExists('therapist_return_availabilities');
        Schema::table('therapist_insurances', function (Blueprint $table): void {
            $table->dropColumn(['free_return', 'return_days']);
        });
    }
};
