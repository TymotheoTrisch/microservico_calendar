# Deploy De Producao Enxuto Para Calendar Global

## Objetivo

Este runbook prepara o microservico para rodar em um PC servidor interno com Docker, focado apenas no consumidor `calendar_global`.

O pacote de producao:

- usa build multi-stage real;
- nao depende de bind mount do codigo;
- nao altera o fluxo atual do `home_office`;
- sobe apenas os servicos obrigatorios para o fluxo atual;
- mantem scheduler e worker, porque o write path de `calendar_global` e assincrono e o sync incremental continua sendo componente oficial do microservico;
- expoe Swagger em `/swagger` e a spec empacotada em `/swagger/openapi.yaml`.

## O que foi removido do build

- `tests/`
- docs de onboarding nao usadas no runtime do `app`
- scripts e artefatos locais fora do fluxo do container
- `vendor/` do host
- `.git/`, `.vscode/`, `.env*` locais
- `storage/` e caches locais
- certificados HTTPS de desenvolvimento
- `pgadmin` do fluxo padrao de producao

## O que foi mantido

- codigo Laravel necessario ao runtime
- migracoes
- `worker`
- `scheduler`
- `postgres`
- `redis`
- `nginx`
- health endpoints `/api/health/live` e `/api/health/ready`
- autenticacao interna do consumidor `calendar_global`
- Swagger empacotado no Nginx para operacao assistida

## Estrategia de build enxuto

### PHP/FPM

- `production`: instala apenas dependencias de runtime, copia o codigo resolvido com `composer install --no-dev` e ativa `opcache`

### Nginx

- imagem propria de producao para `calendar_global`
- inclui apenas `public/`, a spec canonica em `/swagger/openapi.yaml` e uma pagina estatica de Swagger UI
- publica apenas porta HTTP por padrao

### Compose

Subida recomendada:

```powershell
Copy-Item .env.calendar-global.production.example .env.calendar-global.production
docker compose --env-file .env.calendar-global.production -f docker-compose.calendar-global.prod.yml up -d --build
```

## Servicos realmente necessarios neste cenario

- `app`
- `worker`
- `scheduler`
- `nginx`
- `postgres`
- `redis`

Nao necessario por padrao:

- `pgadmin`
- consumidor `home_office`

## Variaveis obrigatorias

Preencha no servidor a partir de [.env.calendar-global.production.example](../../.env.calendar-global.production.example):

- `APP_KEY`
- `APP_URL`
- `APP_HTTP_PORT`
- `DB_DATABASE`
- `DB_USERNAME`
- `DB_PASSWORD`
- `REDIS_PASSWORD`
- `INTERNAL_AUTH_CONSUMERS_JSON`
- `MICROSOFT_GRAPH_TENANT_ID`
- `MICROSOFT_GRAPH_CLIENT_ID`
- `MICROSOFT_GRAPH_CLIENT_SECRET`

Importantes para operacao:

- `LOG_LEVEL`
- `SYNC_INCREMENTAL_SCHEDULE_CRON`
- `INTERNAL_RATE_LIMIT_PER_MINUTE`
- `INTERNAL_INVALID_RATE_LIMIT_PER_MINUTE`

## Credenciais seguras do Calendar Global

### Escopos e capabilities necessarios

`calendar_global` precisa de:

- `events.read`
- `events.write`
- `events.respond`
- `events.cancel`
- `events.forward`
- `sync.read`
- `sync.admin`
- `holidays.reconcile`
- `capabilities.organization_override=true`

### Gerar segredos fortes

No PC operador, execute:

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\generate-calendar-global-prod-secrets.ps1
```

O script gera:

- bearer token interno com alta entropia
- signing secret com alta entropia
- JSON pronto para colar em `INTERNAL_AUTH_CONSUMERS_JSON`

### Onde inserir

1. copie [.env.calendar-global.production.example](../../.env.calendar-global.production.example) para `.env.calendar-global.production`
2. gere um `APP_KEY`:

```powershell
docker compose --env-file .env.calendar-global.production -f docker-compose.calendar-global.prod.yml run --rm app php artisan key:generate --show
```

3. cole os valores gerados pelo script nas variaveis:

- `INTERNAL_AUTH_CONSUMERS_JSON`
- `DB_PASSWORD`
- `REDIS_PASSWORD`
- `MICROSOFT_GRAPH_CLIENT_SECRET`

### Regra de seguranca

`INTERNAL_AUTH_REJECT_PLACEHOLDER_CREDENTIALS=true` faz a API protegida recusar configuracoes com placeholders evidentes em producao.

## Como subir

1. copie o pacote enxuto para o servidor
2. ajuste `.env.calendar-global.production`
3. construa e suba:

```powershell
docker compose --env-file .env.calendar-global.production -f docker-compose.calendar-global.prod.yml up -d --build
```

4. antes de migrar, confirme backup e restore:

```powershell
New-Item -ItemType Directory -Force .\backups
docker compose --env-file .env.calendar-global.production -f docker-compose.calendar-global.prod.yml exec -T postgres sh -lc 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Fc -f /tmp/calendar-before-deploy.dump'
docker compose --env-file .env.calendar-global.production -f docker-compose.calendar-global.prod.yml cp postgres:/tmp/calendar-before-deploy.dump .\backups\calendar-before-deploy.dump
```

Valide que o arquivo foi copiado para fora do volume Docker e que existe um procedimento de restore testado para o mesmo dump antes de seguir em banco com dados reais.

5. revise migracoes pendentes:

```powershell
docker compose --env-file .env.calendar-global.production -f docker-compose.calendar-global.prod.yml exec app php artisan migrate --pretend
```

Migracoes de indices JSON em tabelas grandes usam `CREATE INDEX CONCURRENTLY` e rodam fora de transacao, mas ainda podem consumir I/O e aumentar custo de escrita durante a criacao. Em banco ja populado, execute fora do horario critico e monitore `sync_jobs`, `audit_logs` e `integration_errors`.

6. rode migracoes:

```powershell
docker compose --env-file .env.calendar-global.production -f docker-compose.calendar-global.prod.yml exec app php artisan migrate --force
```

## Como validar saude

### Containers

```powershell
docker compose --env-file .env.calendar-global.production -f docker-compose.calendar-global.prod.yml ps
```

### Liveness

```powershell
curl http://localhost:48180/api/health/live
```

### Readiness

```powershell
curl http://localhost:48180/api/health/ready
```

### Swagger

```text
http://localhost:48180/swagger
http://localhost:48180/swagger/openapi.yaml
```

## Como testar a comunicacao do Calendar Global

Teste de leitura autenticada:

```powershell
curl "http://localhost:48180/api/events" ^
  -H "Authorization: Bearer <CALENDAR_GLOBAL_ACCESS_TOKEN>" ^
  -H "X-Source-System: calendar_global" ^
  -H "X-Request-Signature: <CALENDAR_GLOBAL_SIGNING_SECRET>"
```

Teste de sync operacional:

```powershell
curl "http://localhost:48180/api/sync-status" ^
  -H "Authorization: Bearer <CALENDAR_GLOBAL_ACCESS_TOKEN>" ^
  -H "X-Source-System: calendar_global" ^
  -H "X-Request-Signature: <CALENDAR_GLOBAL_SIGNING_SECRET>"
```

Resultado esperado:

- `200 OK`
- corpo JSON valido
- Swagger acessivel em `/swagger`

## Rotas principais do pacote

- `GET /api/health/live`
- `GET /api/health/ready`
- `POST /api/events`
- `PATCH /api/events/{eventId}`
- `DELETE /api/events/{eventId}`
- `GET /api/events`
- `GET /api/events/{eventId}`
- `GET /api/calendar-view`
- `POST /api/events/{eventId}/respond`
- `POST /api/events/{eventId}/cancel`
- `POST /api/events/{eventId}/forward`
- `GET /api/sync-status`
- `DELETE /api/sync/accounts/{calendarAccountId}`
- `POST /api/sync/accounts/{calendarAccountId}/full`
- `POST /api/sync/accounts/{calendarAccountId}/incremental`
- `POST /api/sync/jobs/{syncJobId}/reprocess`
- `GET /swagger`
- `GET /swagger/openapi.yaml`

## Atualizacao

1. gere novo pacote
2. copie para o servidor sem apagar `.env.calendar-global.production`
3. rode novamente:

```powershell
docker compose --env-file .env.calendar-global.production -f docker-compose.calendar-global.prod.yml up -d --build
docker compose --env-file .env.calendar-global.production -f docker-compose.calendar-global.prod.yml exec app php artisan migrate --force
```

## Rollback

Rollback operacional simples:

1. mantenha o ultimo pacote validado salvo fora do repositorio ativo
2. restaure o pacote anterior
3. rode:

```powershell
docker compose --env-file .env.calendar-global.production -f docker-compose.calendar-global.prod.yml up -d --build
```

Se a mudanca incluiu migration destrutiva, o rollback de banco precisa ser planejado separadamente antes da volta do codigo.

## Backup e restore

Antes de cada deploy com migracoes, mantenha um dump externo ao servidor Docker e registre o caminho do pacote de aplicacao que sera usado em caso de volta. O rollback de codigo nao desfaz mudanca de schema automaticamente.

Restore deve ser validado em ambiente descartavel antes do primeiro uso em producao. Para restaurar, pare `app`, `worker` e `scheduler`, recrie o banco alvo conforme a politica local e aplique o dump com `pg_restore` usando as credenciais do `.env.calendar-global.production`.

## Limitacoes remanescentes

- o protocolo interno de `X-Request-Signature` continua sendo segredo estatico compartilhado, nao HMAC por payload
- TLS nao e terminado dentro do compose de producao; o recomendado e terminar TLS em proxy ou rede corporativa externa ao stack
- operacoes de escrita `calendar_global` continuam dependendo de worker, redis e credenciais validas do Microsoft Graph
