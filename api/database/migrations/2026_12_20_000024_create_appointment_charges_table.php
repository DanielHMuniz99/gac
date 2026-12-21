<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_charges', function (Blueprint $table): void {
            $table->id();
            $table->char('uid', 32)->unique();
            $table->foreignId('appointment_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('description', 255);
            $table->decimal('amount', 10, 2);
            $table->string('status', 24)->default('pending');
            $table->timestamps();
            $table->index(['status', 'created_at'], 'ap_charge_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_charges');
    }
};
