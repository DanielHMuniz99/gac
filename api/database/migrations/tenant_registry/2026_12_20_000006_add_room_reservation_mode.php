<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_schedule_settings', function (Blueprint $table): void {
            $table->string('room_reservation_mode', 16)->default('at_start');
        });
    }

    public function down(): void
    {
        Schema::table('tenant_schedule_settings', function (Blueprint $table): void {
            $table->dropColumn('room_reservation_mode');
        });
    }
};
