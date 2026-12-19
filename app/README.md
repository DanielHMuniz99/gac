# GACC

## Executar localmente

Para subir frontend, API, MySQL, registro central de tenants e RabbitMQ juntos,
siga o [README da raiz](../README.md). A aplicação local usa
`http://gacc.localhost:5100`; o Vite encaminha `/api` à API mantendo o
subdomínio para selecionar o banco da empresa.

O painel privado de administração fica em `http://admin.localhost:5100`.
Crie a conta administrativa pela CLI (`platform-admin:create`); não há cadastro
público. A tela lista empresas, inicia o provisionamento isolado e permite
repetir uma tentativa que falhou.

A autenticação usa sessão Laravel e proteção CSRF. O primeiro usuário master
da primeira empresa é criado conforme o README da raiz. Para novas empresas, o
master recebe um convite de uso único ou, no ambiente local quando configurado,
é criado com uma senha padrão.

Cada subdomínio ativo seleciona um banco MySQL separado, com usuários, pacientes,
formulários, sessões e papéis próprios. O papel (`master` ou `therapist`) fica
no usuário daquele banco; somente um master ativo pode listar ou cadastrar
terapeutas. O cadastro de novas empresas e bancos é feito pelo painel da
plataforma ou pelo comando `php artisan tenants:create`,
documentados no README da raiz.
As tabelas legadas `tenants` e `tenant_user` não são usadas para autorização;
os papéis legados são copiados para `users` pela migração. Se houver papéis
conflitantes ou desconhecidos nos dados antigos, a migração será interrompida
para revisão.

Para criar dados de exemplo, defina `MASTER_SEED_PASSWORD` em `api/.env` e execute `php artisan db:seed --class=MasterUserSeeder` em `api/`. O seeder cria o usuário `admin@example.com` com o papel `master`. Ele é restrito a ambientes `local` e `testing`, não altera usuários existentes e não redefine a senha ao ser executado novamente. Nunca use credenciais de exemplo em produção.

Em produção, configure DNS curinga e HTTPS para os subdomínios das empresas,
sirva o frontend e encaminhe `/api` para o Laravel preservando o host original.
Use cookies seguros (`SESSION_SECURE_COOKIE=true`) e execute as migrações antes
de receber acessos.

A migração de sessões reutiliza uma tabela `sessions` existente com as colunas esperadas. Para preservar possíveis dados anteriores, seu rollback não remove essa tabela.

## Rotas

| URL | Tela | Acesso |
| --- | --- | --- |
| `/` | Visão geral | Todos |
| `/primeiro-acesso` | Definir senha do convite | Master convidado |
| `/terapeutas` | Terapeutas | Master |
| `/pacientes` | Pacientes | Master |

Usuários sem sessão veem o login e, após entrar, permanecem na URL solicitada. Em produção, o servidor web deve devolver `index.html` para qualquer rota que não seja arquivo estático nem `/api`.
