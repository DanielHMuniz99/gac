<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MasterUserSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Este seeder é permitido apenas em ambientes local e de teste.');
        }

        $password = config('seeding.master_password');

        if (! is_string($password) || $password === '') {
            throw new RuntimeException('Defina MASTER_SEED_PASSWORD no ambiente antes de executar o seeder.');
        }

        DB::transaction(function () use ($password): void {
            $user = User::where('email', 'admin@example.com')->first();

            if ($user) {
                if ($user->role !== 'master') {
                    throw new RuntimeException('O e-mail de exemplo já pertence a outro usuário. Nenhum usuário foi alterado.');
                }

                return;
            }

            $user = new User([
                'name' => 'Admin',
                'email' => 'admin@example.com',
                'password' => $password,
            ]);
            $user->role = 'master';
            $user->save();
        });

        $this->command->info('Usuário master de exemplo disponível neste banco.');
    }
}
