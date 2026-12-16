# GACC

## Executar localmente

1. Configure o banco e a chave da aplicação em `api/.env` e execute, em `api/`, `php artisan migrate` e `php artisan serve`.
2. Em `app/`, copie `.env.example` para `.env.local` e ajuste `API_PROXY_TARGET` para o endereço exibido pelo Laravel, por exemplo `http://127.0.0.1:8001`.
3. Em `app/`, execute `npm install` e `npm run dev`. Acesse o endereço informado pelo Vite.

O Vite encaminha `/api` para `API_PROXY_TARGET`, que usa `http://127.0.0.1:8000` por padrão. Se o Laravel iniciar em outra porta, atualize `.env.local` e reinicie o Vite. Como alternativa, use `php artisan serve --port=8001` para solicitar uma porta específica; confira sempre o endereço exibido pelo comando.

A autenticação usa sessão Laravel e proteção CSRF; não há cadastro público. Para criar um usuário, use `php artisan tinker` em `api/` e, no console interativo, execute:

```php
App\Models\User::create(['name' => 'Nome', 'email' => 'usuario@exemplo.com', 'password' => 'uma-senha-forte']);
```

Substitua os valores e use uma senha forte; o modelo salva a senha com hash. O seeder de exemplo contém credenciais de teste e não deve ser executado em produção.

Cada instalação da API deve apontar para o banco de uma única empresa. O papel (`master` ou `therapist`) fica no usuário desse banco; somente um master ativo pode listar ou cadastrar terapeutas. A migração de papéis preserva os registros antigos de `tenants` e `tenant_user`, mas eles não são usados para autorização. Se houver papéis antigos conflitantes ou desconhecidos, a migração será interrompida para revisão.

Para criar dados de exemplo, defina `MASTER_SEED_PASSWORD` em `api/.env` e execute `php artisan db:seed --class=MasterUserSeeder` em `api/`. O seeder cria o usuário `admin@example.com` com o papel `master`. Ele é restrito a ambientes `local` e `testing`, não altera usuários existentes e não redefine a senha ao ser executado novamente. Nunca use credenciais de exemplo em produção.

Em produção, sirva o frontend e encaminhe `/api` para o Laravel no mesmo domínio, usando HTTPS e cookies seguros (`SESSION_SECURE_COOKIE=true`). Execute as migrações antes de receber acessos.

A migração de sessões reutiliza uma tabela `sessions` existente com as colunas esperadas. Para preservar possíveis dados anteriores, seu rollback não remove essa tabela.

## Rotas

| URL | Tela | Acesso |
| --- | --- | --- |
| `/` | Visão geral | Todos |
| `/terapeutas` | Terapeutas | Master |
| `/pacientes` | Pacientes | Master |

Usuários sem sessão veem o login e, após entrar, permanecem na URL solicitada. Em produção, o servidor web deve devolver `index.html` para qualquer rota que não seja arquivo estático nem `/api`.
