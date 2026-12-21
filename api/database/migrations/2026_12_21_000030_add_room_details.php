<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table): void {
            $table->string('type', 120)->nullable();
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->string('color', 7)->nullable();
            $table->string('operational_status', 16)->default('active');
            $table->text('resources')->nullable();
            $table->text('notes')->nullable();
        });

        DB::table('rooms')->where('is_active', false)->update(['operational_status' => 'inactive']);
    }

    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table): void {
            $table->dropColumn(['type', 'capacity', 'color', 'operational_status', 'resources', 'notes']);
        });
    }
};
