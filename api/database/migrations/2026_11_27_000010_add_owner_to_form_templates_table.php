<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('form_templates', function (Blueprint $table): void {
            $table->foreignId('owner_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignId('source_template_id')->nullable()->constrained('form_templates')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('form_templates', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('source_template_id');
            $table->dropConstrainedForeignId('owner_id');
        });
    }
};
