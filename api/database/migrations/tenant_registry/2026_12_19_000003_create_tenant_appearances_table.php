<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_appearances', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->primary()->constrained('tenants')->cascadeOnDelete();
            $table->string('browser_title', 100)->nullable();
            $table->string('primary_color', 7)->nullable();
            $table->string('login_message', 255)->nullable();
            $table->mediumText('logo_data')->nullable();
            $table->string('logo_mime', 32)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_appearances');
    }
};
