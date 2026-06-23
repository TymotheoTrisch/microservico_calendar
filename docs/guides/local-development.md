# Execucao Local

## Objetivo

Este documento descreve o ambiente local unificado do microservico. Em desenvolvimento, `home_office` e `calendar_global` rodam juntos no mesmo stack, usando `.env` como fonte principal de configuracao.

Os arquivos `.env.production.example`, `.env.calendar-global.production.example`, `docker-compose.prod.yml` e `docker-compose.calendar-global.prod.yml` continuam existindo para cenarios de deploy. Eles nao sao o fluxo recomendado para desenvolvimento diario.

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
INTERNAL_AUTH_CONSUMERS_JSON=<json-com-home_office-e-calendar_global>
```

Consumidores esperados no JSON:

- `home_office`: `events.read`, `events.write`
- `calendar_global`: `events.read`, `events.write`, `events.respond`, `events.cancel`, `events.forward`, `sync.read`, `sync.admin`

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

### `home_office`

```powershell
curl -X POST "http://localhost:48080/api/events" ^
  -H "Authorization: Bearer <JWT_ENTRA_HOME_OFFICE>" ^
  -H "X-Source-System: home_office" ^  -H "Content-Type: application/json" ^
  -d "{\"owner_email\":\"employee@example.com\",\"title\":\"Home office manual\",\"starts_at\":\"2026-04-10T00:00:00-03:00\",\"ends_at\":\"2026-04-11T00:00:00-03:00\",\"timezone\":\"America/Sao_Paulo\",\"is_all_day\":true,\"show_as\":\"free\",\"idempotency_key\":\"manual-home-office-1\",\"metadata\":{\"graph_publication_profile\":\"default\"}}"
```

### `calendar_global`

```powershell
curl -X POST "http://localhost:48080/api/events" ^
  -H "Authorization: Bearer <JWT_ENTRA_CALENDAR_GLOBAL>" ^
  -H "X-Source-System: calendar_global" ^
  -H "Content-Type: application/json" ^
-d "{\"owner_email\":\"employee@example.com\",\"title\":\"Reuniao manual\",\"starts_at\":\"2026-04-10T09:00:00-03:00\",\"ends_at\":\"2026-04-10T10:00:00-03:00\",\"timezone\":\"America/Sao_Paulo\",\"is_all_day\":false,\"show_as\":\"busy\",\"external_reference\":\"manual-calendar-global-1\",\"idempotency_key\":\"manual-calendar-global-1\",\"metadata\":{\"graph_publication_profile\":\"default\"}}"
```

Consultar status operacional com `calendar_global`:

```powershell
curl "http://localhost:48080/api/sync-status" ^
  -H "Authorization: Bearer <JWT_ENTRA_CALENDAR_GLOBAL>" ^
  -H "X-Source-System: calendar_global"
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

- `docs/guides/api.md`
- `docs/integrations/home-office.md`
- `docs/integrations/calendar-global.md`
- `docs/guides/authentication.md`
- `docs/integrations/calendar-global-events.md`
- `docs/operations/test-calendar-global.md`
