# GACC

Aplicação web com frontend Vue/Vite, API Laravel, banco MySQL e filas RabbitMQ.
Para desenvolvimento local, o jeito mais simples de iniciar todos os serviços é
com Docker Compose.

## Pré-requisitos

- Docker instalado e em execução
- Docker Compose v2 (`docker compose`)

## Iniciar o projeto

Na raiz do repositório, execute:

```bash
docker compose up --build
```

Na primeira execução, o Compose baixa as imagens, instala as dependências da
API e do frontend, gera a chave da aplicação, prepara o registro central e
executa as migrações do banco.
Esse processo pode levar alguns minutos. Quando os serviços estiverem prontos,
acesse:

- **Aplicação da primeira empresa:** http://gacc.localhost:5100
- **Administração das empresas:** http://admin.localhost:5100
- **API da primeira empresa:** http://gacc.localhost:8100
- **Painel do RabbitMQ:** http://localhost:15672
  - Usuário: `clinical_user`
  - Senha: `local_dev_password`

Para deixar os serviços rodando em segundo plano:

```bash
docker compose up --build -d
docker compose ps
```

## Criar o usuário inicial

Crie sua conta privada de administração da plataforma pelo comando abaixo. Não
existe cadastro público para essa conta:

```bash
docker compose exec tenant-provisioner \
  php artisan platform-admin:create "Seu nome" seu-email@exemplo.com
```

O comando solicita uma senha forte. Depois, entre em
http://admin.localhost:5100.

Para entrar na primeira empresa local, o seeder cria um usuário master com o
e-mail `admin@example.com`. Antes de executá-lo, defina uma senha forte para
esse usuário em `api/.env`, usando `MASTER_SEED_PASSWORD`. Esse arquivo é criado
automaticamente e não deve ser compartilhado nem publicado.

Depois, execute na raiz do repositório:

```bash
docker compose exec api php artisan db:seed --class=MasterUserSeeder
```

Entre em http://gacc.localhost:5100 com `admin@example.com` e a senha definida em
`MASTER_SEED_PASSWORD`. Esse seeder só funciona em ambientes `local` e
`testing`, e não altera um usuário que já exista.

## Comandos úteis

Ver os serviços e seus estados:

```bash
docker compose ps
```

Ver os logs:

```bash
docker compose logs -f
docker compose logs -f api
docker compose logs -f tenant-provisioner queue-worker
```

Parar os serviços sem apagar os dados:

```bash
docker compose down
```

Iniciá-los novamente:

```bash
docker compose up -d
```

O banco e os dados do RabbitMQ ficam em volumes Docker e são preservados ao
parar os serviços. **Atenção:** o comando abaixo também apaga esses volumes e
os dados armazenados neles:

```bash
docker compose down -v
```

## Multiempresa: bancos e subdomínios

Cada empresa tem um banco MySQL próprio com seus usuários e dados. Um banco
central separado guarda o cadastro dos tenants e as credenciais de conexão
criptografadas. A API identifica a empresa pelo subdomínio antes de carregar a
sessão ou autenticar o usuário; usuários e sessões ficam separados por empresa.
O banco atual `clinical_platform` é registrado como a primeira empresa,
`gacc.localhost`.

## Cadastro de empresas

```bash
docker compose exec tenant-provisioner \
  php artisan tenants:create "Clínica Exemplo" clinica-exemplo
```

O comando solicita o nome e e-mail do primeiro master. O jeito recomendado é
cadastrar a empresa no painel http://admin.localhost:5100: o serviço isolado
cria um banco e usuário MySQL exclusivos, executa migrações e importa os
formulários padrão em segundo plano.

Para criar o master local com uma senha padrão, configure
`TENANT_LOCAL_MASTER_PASSWORD` em `api/.env` e reinicie o serviço
`tenant-provisioner`. O master entra com o e-mail informado no cadastro e essa
senha. Isso só funciona com `APP_ENV=local`; não use essa configuração em
produção. Ela não altera senhas de usuários já ativos. Em uma nova tentativa
de provisionamento, um master com convite ainda não utilizado passa a usar a
senha local e o convite anterior é invalidado.

Sem essa configuração, ou fora do ambiente local, é enviado um convite de uso
único ao master para definir a senha. Convites expiram em 7 dias. Acompanhe
falhas em **Empresas** no painel e solicite nova tentativa por lá.

Depois que o provisionamento terminar, a empresa estará em
http://clinica-exemplo.localhost:5100. Use um slug DNS válido, sem espaços ou
acentos, diferente de `admin`. Para envio real de convites, configure SMTP em
`api/.env`; o exemplo local registra o conteúdo do e-mail no log.

Em produção, defina `TENANT_ROOT_DOMAIN` para o domínio da plataforma e
configure DNS curinga (por exemplo, `*.sua-plataforma.com`) e HTTPS curinga no
servidor/reverse proxy. Todos os subdomínios devem chegar à mesma aplicação,
que seleciona o banco pelo nome do subdomínio. O projeto não cria registros DNS
nem certificados. O proxy precisa preservar o host original na chamada à API.

O banco central e os bancos de empresas devem existir no servidor MySQL. A
conta com privilégios para criar bancos e usuários é usada apenas pelo serviço
`tenant-provisioner` e pelo bootstrap de execução única; ela não é injetada no
serviço web `api`. Em Compose, configure
`TENANT_PROVISIONER_DB_USERNAME` e `TENANT_PROVISIONER_DB_PASSWORD` no `.env` da
raiz do projeto (não em `api/.env`). Os valores padrão são apenas para
desenvolvimento. Mantenha `APP_KEY` estável: as credenciais de banco dos tenants
são criptografadas com essa chave.

O DNS e o proxy reverso são configurados fora do painel. Em produção, configure
`TENANT_ROOT_DOMAIN`, `TENANT_INVITATION_URL` e DNS/HTTPS curinga para
`admin.<domínio>` e `<slug>.<domínio>`. Encaminhe as requisições para o frontend
e para a API preservando o `Host` original. Configure SMTP, cookies HTTPS
(`SESSION_SECURE_COOKIE=true`) e monitore os logs do worker.

Após atualizar o código com novas migrações do registro central, execute o
bootstrap novamente e reinicie os serviços:

```bash
docker compose run --rm tenant-bootstrap
docker compose up -d --build
```

## Portas

O Compose publica o frontend em `5100`, a API em `8100`, o MySQL em `3309`, o
RabbitMQ em `5672` e o painel de gerenciamento do RabbitMQ em `15672`. Se uma
dessas portas já estiver ocupada, ajuste o mapeamento correspondente em
`compose.yaml`.

## Produção

O `compose.yaml` deste repositório é voltado ao desenvolvimento local: usa
credenciais de exemplo, publica portas de serviços e monta o código-fonte nos
containers. Não o exponha diretamente à internet nem reutilize essas
credenciais em produção. Para publicar a aplicação, configure segredos e
serviços apropriados ao ambiente, use HTTPS e execute as migrações antes de
liberar o acesso.
