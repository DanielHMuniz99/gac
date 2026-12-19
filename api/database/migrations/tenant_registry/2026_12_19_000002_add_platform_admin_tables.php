<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->string('database_username', 64)->nullable()->change();
            $table->text('database_password')->nullable()->change();
            $table->string('status', 32)->default('active')->index();
            $table->string('provisioning_master_name')->nullable();
            $table->string('provisioning_master_email')->nullable();
            $table->text('provisioning_error')->nullable();
            $table->boolean('invitation_dispatched')->default(false);
        });

        Schema::create('platform_admins', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        if (! Schema::hasTable('sessions')) {
            Schema::create('sessions', function (Blueprint $table): void {
                $table->string('id')->primary();
                $table->foreignId('user_id')->nullable()->index();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->longText('payload');
                $table->integer('last_activity')->index();
            });
        }

        if (! Schema::hasTable('cache')) {
            Schema::create('cache', function (Blueprint $table): void {
                $table->string('key')->primary();
                $table->mediumText('value');
                $table->integer('expiration')->index();
            });
        }

        if (! Schema::hasTable('cache_locks')) {
            Schema::create('cache_locks', function (Blueprint $table): void {
                $table->string('key')->primary();
                $table->string('owner');
                $table->integer('expiration')->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_admins');

        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn([
                'status',
                'provisioning_master_name',
                'provisioning_master_email',
                'provisioning_error',
                'invitation_dispatched',
            ]);
            $table->string('database_username', 64)->nullable(false)->change();
            $table->text('database_password')->nullable(false)->change();
        });
    }
};
