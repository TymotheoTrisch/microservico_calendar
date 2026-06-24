# Deploy e Operacao

Documento central para instalar, atualizar e operar a aplicacao em servidor real. Inclui deploy baixando direto do Git, Docker Compose, variaveis de ambiente, migrations, cache, workers, scheduler, logs, backup, restore, smoke test, rollback e ambiente local.


## Deploy de producao

## Preparacao Do Servidor

1. Instalar Docker, Docker Compose e Git.
2. Configurar DNS ou IP fixo.
3. Preparar TLS/proxy.
4. Clonar o repositorio direto do GitHub.
5. Criar `.env` real a partir de `.env.production.example`.
6. Gerar `APP_KEY`.
7. Definir senhas fortes de PostgreSQL e Redis.
8. Configurar Microsoft Graph e Microsoft Entra.

Clone inicial sugerido:

```bash
git clone https://github.com/TymotheoTrisch/microservico_calendar.git calendar-integration-service
cd calendar-integration-service
git checkout main
```

Atualizacao de uma instalacao ja clonada:

```bash
cd calendar-integration-service
git fetch --all --prune
git checkout main
git pull --ff-only
```

## Build E Banco Novo

```bash
docker compose build
docker compose up -d postgres redis
docker compose run --rm app php artisan migrate --force
docker compose run --rm app php artisan migrate:status
```

Se houver seed obrigatorio definido para o ambiente, rode explicitamente:

```bash
docker compose run --rm app php artisan db:seed --force
```

## Cache

```bash
docker compose run --rm app php artisan optimize:clear
docker compose run --rm app php artisan config:cache
docker compose run --rm app php artisan route:cache
```

Nao rode `php artisan view:cache`.

## Subida

```bash
docker compose up -d app worker scheduler nginx
docker compose exec app php artisan queue:restart
docker compose ps
```

## Validacao

```bash
docker compose exec -T app php artisan route:list --path=api/admin
docker compose exec -T app composer validate --strict
docker compose logs --tail=200 app
docker compose logs --tail=200 worker
```

Depois execute o smoke test descrito na secao de operacao diaria deste arquivo.

## Rollback

```bash
docker compose stop worker scheduler
git checkout <commit-anterior>
docker compose build
docker compose up -d app worker scheduler nginx
docker compose exec app php artisan queue:restart
```

Se houve mudanca destrutiva de dados, restaure o backup validado antes de subir a versao anterior.


## Operacao diaria

## Pre-Requisitos

- Docker e Docker Compose.
- Git.
- Portas HTTP/HTTPS disponiveis.
- DNS ou IP fixo para acesso.
- TLS no proxy ou Nginx externo.
- Acesso administrativo ao servidor.

## `.env` De Producao

Valores minimos:

```env
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:...
APP_URL=https://dominio-ou-ip

DB_CONNECTION=pgsql
DB_HOST=postgres
DB_PORT=5432
DB_DATABASE=calendar_integration
DB_USERNAME=calendar
DB_PASSWORD=...

REDIS_HOST=redis
QUEUE_CONNECTION=redis
CACHE_STORE=redis
SESSION_DRIVER=redis

ADMIN_OPERATIONAL_TOKEN_TEST_ENABLED=false
ADMIN_OPERATIONAL_TOKEN_TEST_BLOCKED_ENVIRONMENTS=production
```

Tambem revise tenant/client/secret do Microsoft Graph e configuracoes Microsoft Entra.

## Deploy Operacional

```bash
git pull
docker compose build
docker compose up -d postgres redis
docker compose run --rm app php artisan migrate --force
docker compose run --rm app php artisan optimize:clear
docker compose run --rm app php artisan config:cache
docker compose run --rm app php artisan route:cache
docker compose up -d app worker scheduler nginx
docker compose exec app php artisan queue:restart
```

Nao execute `php artisan view:cache`: o projeto nao possui `resources/views`.

## Workers

O worker deve rodar separado do app:

```bash
php artisan queue:work redis --queue=sync,default --sleep=1 --tries=5 --backoff=5
```

No compose local essa configuracao ja esta no servico `worker`.

## Scheduler

O scheduler deve rodar separado:

```bash
php artisan schedule:work
```

No compose local essa configuracao ja esta no servico `scheduler`.

## Logs

```bash
docker compose logs -f app
docker compose logs -f worker
docker compose logs -f scheduler
docker compose logs -f nginx
docker compose logs -f postgres
docker compose logs -f redis
```

## Backup

```bash
docker compose exec -T postgres sh -lc 'pg_dump -U "$POSTGRES_USER" -Fc -f /tmp/backup_pre_deploy.dump "$POSTGRES_DB"'
docker compose cp postgres:/tmp/backup_pre_deploy.dump ./backup_pre_deploy.dump
```

## Restore De Validacao

```bash
docker compose exec -T postgres sh -lc 'dropdb -U "$POSTGRES_USER" --if-exists restore_validation && createdb -U "$POSTGRES_USER" restore_validation && pg_restore -U "$POSTGRES_USER" -d restore_validation /tmp/backup_pre_deploy.dump'
```

## Smoke Test Pos-Deploy

1. Login admin.
2. Criar, editar e desativar consumer.
3. Criar credencial.
4. Configurar grants, scopes e operations.
5. Criar evento generico.
6. Listar eventos.
7. Abrir detalhe do evento.
8. Validar calendar view.
9. Validar sync status.
10. Validar telemetry.
11. Validar reconciliation.
12. Executar full sync, incremental sync e range sync.
13. Reprocessar job `graph_event_*`.
14. Verificar logs sem token/secret.

## Rollback

1. Pausar entrada de trafego quando possivel.
2. Parar workers.
3. Voltar para commit/imagem anterior.
4. Restaurar backup se o schema ou dados exigirem.
5. Subir stack.
6. Rodar smoke test.
7. Reiniciar worker com `queue:restart`.


## Desenvolvimento e validacao local

## Objetivo

Este documento descreve o ambiente local unificado do microservico. Em desenvolvimento, `hr_system` e `external_partner` rodam juntos no mesmo stack, usando `.env` como fonte principal de configuracao.

Os arquivos `.env.production.example`, `.env.external-partner.production.example`, `docker-compose.prod.yml` e `docker-compose.external-partner.prod.yml` continuam existindo para cenarios de deploy. Eles nao sao o fluxo recomendado para desenvolvimento diario.

## Servicos Do Ambiente

O ambiente local usa `docker-compose.yml` com:

- `app`
- `worker`
- `scheduler`
- `nginx`
- `postgres`
- `pgadmin`
- `redis`

O PHP usa o target `development` do Dockerfile e monta o codigo local por bind mount. Alteracoes no codigo ficam visiveis no container sem rebuild da imagem, exceto quando houver mudanca em Dockerfile, extensoes ou dependencias de sistema.

## Fluxo Recomendado

1. Gere segredos locais para os dois consumidores:

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\generate-development-secrets.ps1
```

2. Atualize `.env` com os valores gerados, preservando suas credenciais do Microsoft Graph quando quiser testar publicacao real.

3. Suba o stack unificado:

```powershell
docker compose up -d --build
docker compose exec app php artisan migrate --force
docker compose ps
```

Se tudo estiver correto, `app`, `nginx`, `postgres` e `redis` devem aparecer como `healthy`.

## Variaveis Essenciais

O `.env` local deve usar:

```text
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:48080
APP_HTTP_PORT=48080
DB_HOST=postgres
DB_DATABASE=calendar_integration
DB_USERNAME=calendar
DB_PASSWORD=<senha-local-forte>
PGADMIN_DEFAULT_EMAIL=admin@localhost.com
PGADMIN_DEFAULT_PASSWORD=<senha-local-forte-para-pgadmin>
PGADMIN_PORT=5050
REDIS_HOST=redis
REDIS_PASSWORD=<senha-local-forte-ou-null>
QUEUE_CONNECTION=redis
CACHE_STORE=redis
INTERNAL_AUTH_REJECT_PLACEHOLDER_CREDENTIALS=false
INTERNAL_AUTH_CONSUMERS_JSON=<json-com-hr_system-e-external_partner>
```

Consumidores esperados no JSON:

- `hr_system`: `events.read`, `events.write`
- `external_partner`: `events.read`, `events.write`, `events.respond`, `events.cancel`, `events.forward`, `sync.read`, `sync.admin`

## Swagger E OpenAPI

Swagger local:

```text
http://localhost:48080/swagger
```

Spec local:

```text
http://localhost:48080/swagger/openapi.yaml
```

Spec canonica do repositorio:

- `docs/api/openapi.yaml`

Se o navegador estiver com a spec em cache, faca `Ctrl+F5`.

## Validacoes Operacionais

Health checks:

```powershell
curl http://localhost:48080/api/health/live
curl http://localhost:48080/api/health/ready
```

Worker e scheduler:

```powershell
docker compose logs worker --tail=100
docker compose logs scheduler --tail=100
```

Sem worker ativo, os jobs assincronos voltados ao Graph ficam pendentes.

## pgAdmin Local

O `pgadmin` existe apenas no `docker-compose.yml` de desenvolvimento. Ele nao faz parte dos composes de producao.

Subir apenas o pgAdmin junto ao stack local:

```powershell
docker compose up -d pgadmin
```

Acessar:

```text
http://localhost:5050
```

Use `PGADMIN_DEFAULT_EMAIL` e `PGADMIN_DEFAULT_PASSWORD` do `.env` para login.

Para cadastrar o PostgreSQL da aplicacao no pgAdmin:

- Host name/address: `postgres`
- Port: `5432`
- Maintenance database: valor de `DB_DATABASE`
- Username: valor de `DB_USERNAME`
- Password: valor de `DB_PASSWORD`

Use sempre o host `postgres`, porque pgAdmin e PostgreSQL estao na mesma rede Docker do projeto local.

## Teste Manual Rapido

### `hr_system`

```powershell
curl -X POST "http://localhost:48080/api/events" ^
  -H "Authorization: Bearer <JWT_ENTRA_hr_system>" ^
  -H "X-Source-System: hr_system" ^  -H "Content-Type: application/json" ^
  -d "{\"owner_email\":\"employee@example.com\",\"title\":\"HR System manual\",\"starts_at\":\"2026-04-10T00:00:00-03:00\",\"ends_at\":\"2026-04-11T00:00:00-03:00\",\"timezone\":\"America/Sao_Paulo\",\"is_all_day\":true,\"show_as\":\"free\",\"idempotency_key\":\"manual-hr-system-1\",\"metadata\":{\"graph_publication_profile\":\"default\"}}"
```

### `external_partner`

```powershell
curl -X POST "http://localhost:48080/api/events" ^
  -H "Authorization: Bearer <JWT_ENTRA_external_partner>" ^
  -H "X-Source-System: external_partner" ^
  -H "Content-Type: application/json" ^
-d "{\"owner_email\":\"employee@example.com\",\"title\":\"Reuniao manual\",\"starts_at\":\"2026-04-10T09:00:00-03:00\",\"ends_at\":\"2026-04-10T10:00:00-03:00\",\"timezone\":\"America/Sao_Paulo\",\"is_all_day\":false,\"show_as\":\"busy\",\"external_reference\":\"manual-external-partner-1\",\"idempotency_key\":\"manual-external-partner-1\",\"metadata\":{\"graph_publication_profile\":\"default\"}}"
```

Consultar status operacional com `external_partner`:

```powershell
curl "http://localhost:48080/api/sync-status" ^
  -H "Authorization: Bearer <JWT_ENTRA_external_partner>" ^
  -H "X-Source-System: external_partner"
```

## Suite Automatizada

A suite automatizada deve rodar sempre com o `phpunit.xml` do repositorio. O bootstrap `tests/bootstrap.php` forca `APP_ENV=testing`, `DB_CONNECTION=sqlite` e `DB_DATABASE=:memory:` antes do Laravel carregar qualquer configuracao.

```powershell
docker compose exec -T app vendor/bin/phpunit
```

Ha duas travas para proteger o banco local:

- comandos destrutivos de schema (`db:wipe`, `migrate:fresh`, `migrate:refresh`, `migrate:reset` e `migrate:rollback`) sao proibidos fora de `APP_ENV=testing`;
- o bootstrap dos testes aborta se PHPUnit nao estiver usando SQLite em memoria.

Nao rode testes com `APP_ENV=local`, `--env=local` ou variaveis de banco PostgreSQL sobrescrevendo o `phpunit.xml`.

## Troubleshooting Local

### A API responde, mas o evento nao aparece no Graph

Verifique:

- se o worker esta ativo
- se `publication` ja foi preenchido
- se `GET /api/sync-status` mostra falha do job correspondente
- se `owner_email` existe no tenant Microsoft Graph usado pelas credenciais locais

### O horario voltou diferente

Se o evento precisa aparecer no horario do Brasil, envie `starts_at` e `ends_at` com offset `-03:00` e `timezone=America/Sao_Paulo`.

### Senha do Postgres mudou depois do volume criado

Se voce trocar `DB_PASSWORD` depois de ja existir volume local do Postgres, atualize a senha do usuario no banco ou recrie o volume local de desenvolvimento.

## Documentos Relacionados

- `docs/INTEGRATION_GUIDE.md`
- `docs/INTEGRATION_GUIDE.md`
- `docs/INTEGRATION_GUIDE.md`
- `docs/FUNCTIONALITIES.md`
- `docs/INTEGRATION_GUIDE.md`
- `docs/operations/test-external-partner.md`
