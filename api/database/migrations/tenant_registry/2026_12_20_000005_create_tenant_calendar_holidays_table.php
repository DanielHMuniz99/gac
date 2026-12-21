<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_schedule_settings', function (Blueprint $table): void {
            $table->string('holiday_mode', 16)->default('block');
        });

        Schema::create('tenant_calendar_holidays', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->date('date');
            $table->string('name', 120);
            $table->string('behavior', 16);
            $table->timestamps();
            $table->unique(['tenant_id', 'date'], 'tch_tenant_date_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_calendar_holidays');
        Schema::table('tenant_schedule_settings', function (Blueprint $table): void {
            $table->dropColumn('holiday_mode');
        });
    }
};
