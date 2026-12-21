<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_series', function (Blueprint $table): void {
            $table->id();
            $table->char('uid', 32)->unique();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('therapist_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('service_id')->constrained()->restrictOnDelete();
            $table->foreignId('insurance_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('frequency', 16);
            $table->unsignedSmallInteger('interval')->default(1);
            $table->json('weekdays')->nullable();
            $table->string('ends_type', 16);
            $table->date('ends_date')->nullable();
            $table->unsignedSmallInteger('occurrence_count')->nullable();
            $table->time('starts_at');
            $table->unsignedSmallInteger('duration_minutes');
            $table->string('status', 16)->default('active');
            $table->timestamps();
            $table->index(['status', 'ends_date'], 'ap_series_status_end_idx');
        });

        Schema::table('appointments', function (Blueprint $table): void {
            $table->foreignId('series_id')->nullable()->constrained('appointment_series')->nullOnDelete();
            $table->date('series_occurrence_date')->nullable();
            $table->unique(['series_id', 'series_occurrence_date'], 'ap_series_date_unique');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropUnique('ap_series_date_unique');
            $table->dropConstrainedForeignId('series_id');
            $table->dropColumn('series_occurrence_date');
        });
        Schema::dropIfExists('appointment_series');
    }
};
