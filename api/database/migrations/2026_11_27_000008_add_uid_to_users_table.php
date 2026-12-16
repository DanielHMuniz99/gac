<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->char('uid', 32)->nullable();
        });

        DB::table('users')->whereNull('uid')->pluck('id')->each(
            fn ($id) => DB::table('users')->where('id', $id)->update(['uid' => bin2hex(random_bytes(16))])
        );

        Schema::table('users', function (Blueprint $table): void {
            $table->unique('uid');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['uid']);
            $table->dropColumn('uid');
        });
    }
};
