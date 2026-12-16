<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_templates', function (Blueprint $table): void {
            $table->id();
            $table->char('uid', 32)->unique();
            $table->string('key');
            $table->unsignedInteger('version');
            $table->string('name');
            $table->string('specialty')->nullable();
            $table->string('source_version')->nullable();
            $table->char('content_hash', 64);
            $table->json('schema');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['key', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_templates');
    }
};
