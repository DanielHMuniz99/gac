<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $roles = DB::table('tenant_user')->select('user_id', 'role')->distinct()->get()->groupBy('user_id');

        foreach ($roles as $userRoles) {
            if ($userRoles->count() !== 1 || ! in_array($userRoles->first()->role, ['master', 'therapist'], true)) {
                throw new RuntimeException('Existem papéis conflitantes ou desconhecidos em tenant_user. Revise-os antes de migrar.');
            }
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->string('role', 32)->default('therapist');
        });

        foreach ($roles as $userId => $userRoles) {
            DB::table('users')->where('id', $userId)->update(['role' => $userRoles->first()->role]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('role');
        });
    }
};
