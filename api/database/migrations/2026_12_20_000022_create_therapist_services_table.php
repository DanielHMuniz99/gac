<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('therapist_services', function (Blueprint $table): void {
            $table->id();
            $table->char('uid', 32)->unique();
            $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['therapist_id', 'service_id'], 'ther_service_unique');
            $table->index(['service_id', 'is_active'], 'ther_service_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('therapist_services');
    }
};
