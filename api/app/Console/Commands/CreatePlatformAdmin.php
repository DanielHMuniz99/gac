<?php

namespace App\Console\Commands;

use App\Models\PlatformAdmin;
use Illuminate\Console\Command;

class CreatePlatformAdmin extends Command
{
    protected $signature = 'platform-admin:create {name} {email}';

    protected $description = 'Cria uma conta administrativa da plataforma, sem cadastro público.';

    public function handle(): int
    {
        $name = trim((string) $this->argument('name'));
        $email = strtolower(trim((string) $this->argument('email')));

        if ($name === '' || mb_strlen($name) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 255) {
            $this->error('Informe um nome e um endereço de e-mail válidos.');

            return self::INVALID;
        }

        if (PlatformAdmin::query()->where('email', $email)->exists()) {
            $this->error('Já existe um administrador da plataforma com esse e-mail.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Senha (mínimo 12 caracteres)');
        $confirmation = (string) $this->secret('Confirme a senha');
        if (mb_strlen($password) < 12 || ! hash_equals($password, $confirmation)) {
            $this->error('A senha deve ter ao menos 12 caracteres e as confirmações precisam coincidir.');

            return self::INVALID;
        }

        PlatformAdmin::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ]);

        $this->info('Administrador da plataforma criado.');

        return self::SUCCESS;
    }
}
