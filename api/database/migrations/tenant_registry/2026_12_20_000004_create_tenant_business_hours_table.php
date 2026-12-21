<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_schedule_settings', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->primary()->constrained('tenants')->cascadeOnDelete();
            $table->boolean('restrict_to_business_hours')->default(false);
            $table->timestamps();
        });

        Schema::create('tenant_business_hours', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->timestamps();
            $table->index(['tenant_id', 'day_of_week'], 'tbh_tenant_day_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_business_hours');
        Schema::dropIfExists('tenant_schedule_settings');
    }
};
