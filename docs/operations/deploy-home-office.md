# Deploy De Producao Enxuto Para Home Office

## Objetivo

Este runbook prepara o microservico para rodar em um PC servidor interno com Docker, focado apenas no consumidor `home_office`.

O pacote de producao:

- usa build multi-stage real;
- nao depende de bind mount do codigo;
- nao embarca docs, testes, assets de swagger, certificados dev ou artefatos locais na imagem;
- sobe apenas os servicos obrigatorios para o fluxo atual;
- mantem scheduler e worker, porque o write path de `home_office` e assincrono e o sync incremental continua sendo componente oficial do microservico.

## O que foi removido do build

- `tests/`
- `docs/`
- `public/swagger/`
- `resources/`
- `scripts/`
- `vendor/` do host
- `.git/`, `.vscode/`, `.env*` locais
- `storage/` e caches locais
- certificados HTTPS de desenvolvimento em `.docker/nginx/certs`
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
- autenticacao interna do consumidor `home_office`

## Estrategia de build enxuto

### PHP/FPM

- `development`: continua aceitando bind mount local e `composer install` sob demanda
- `production`: instala apenas dependencias de runtime, copia o codigo ja resolvido com `composer install --no-dev` e ativa `opcache`

### Nginx

- imagem propria de producao, contendo apenas `public/` e config de proxy
- sem swagger local
- sem certificados self-signed de desenvolvimento
- somente porta HTTP publicada por padrao

### Compose

Subida recomendada:

```powershell
docker compose -f docker-compose.prod.yml up -d --build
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
- `calendar_global` como consumidor autenticado

## Variaveis obrigatorias

Preencha no servidor a partir de [.env.production.example](../../.env.production.example):

- `APP_KEY`
- `APP_URL`
- `DB_DATABASE`
- `DB_USERNAME`
- `DB_PASSWORD`
- `REDIS_PASSWORD`
- `INTERNAL_AUTH_CONSUMERS_JSON`
- `MICROSOFT_GRAPH_TENANT_ID`
- `MICROSOFT_GRAPH_CLIENT_ID`
- `MICROSOFT_GRAPH_CLIENT_SECRET`

Importantes para operacao:

- `APP_HTTP_PORT`
- `LOG_LEVEL`
- `SYNC_INCREMENTAL_SCHEDULE_CRON`
- `INTERNAL_RATE_LIMIT_PER_MINUTE`
- `INTERNAL_INVALID_RATE_LIMIT_PER_MINUTE`

## Credenciais seguras do Home Office

### Escopos e capabilities necessarios

`home_office` precisa apenas de:

- `events.read`
- `events.write`
- `capabilities.organization_override=true`

Nao inclua por padrao:

- `sync.read`
- `sync.admin`
- `events.respond`
- `events.cancel`
- `events.forward`
- `holidays.reconcile`

### Gerar segredos fortes

No PC operador, execute:

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\generate-home-office-prod-secrets.ps1
```

O script gera:

- bearer token interno com alta entropia
- signing secret com alta entropia
- JSON pronto para colar em `INTERNAL_AUTH_CONSUMERS_JSON`

### Onde inserir

1. copie [.env.production.example](../../.env.production.example) para `.env` no servidor
2. gere um `APP_KEY`:

```powershell
docker compose -f docker-compose.prod.yml run --rm app php artisan key:generate --show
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
2. ajuste `.env`
3. construa e suba:

```powershell
docker compose -f docker-compose.prod.yml up -d --build
```

4. antes de migrar, confirme backup e restore:

```powershell
New-Item -ItemType Directory -Force .\backups
docker compose -f docker-compose.prod.yml exec -T postgres sh -lc 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Fc -f /tmp/calendar-before-deploy.dump'
docker compose -f docker-compose.prod.yml cp postgres:/tmp/calendar-before-deploy.dump .\backups\calendar-before-deploy.dump
```

Valide que o arquivo foi copiado para fora do volume Docker e que existe um procedimento de restore testado para o mesmo dump antes de seguir em banco com dados reais.

5. revise migracoes pendentes:

```powershell
docker compose -f docker-compose.prod.yml exec app php artisan migrate --pretend
```

Migracoes de indices JSON em tabelas grandes usam `CREATE INDEX CONCURRENTLY` e rodam fora de transacao, mas ainda podem consumir I/O e aumentar custo de escrita durante a criacao. Em banco ja populado, execute fora do horario critico e monitore `sync_jobs`, `audit_logs` e `integration_errors`.

6. rode migracoes:

```powershell
docker compose -f docker-compose.prod.yml exec app php artisan migrate --force
```

## Como validar saude

### Containers

```powershell
docker compose -f docker-compose.prod.yml ps
```

### Liveness

```powershell
curl http://localhost:48080/api/health/live
```

### Readiness

```powershell
curl http://localhost:48080/api/health/ready
```

## Como testar a comunicacao do Home Office

Teste de leitura autenticada:

```powershell
curl "http://localhost:48080/api/events" ^
  -H "Authorization: Bearer <HOME_OFFICE_ACCESS_TOKEN>" ^
  -H "X-Source-System: home_office" ^
  -H "X-Request-Signature: <HOME_OFFICE_SIGNING_SECRET>"
```

Resultado esperado:

- `200 OK`
- corpo JSON valido
- sem uso de token do Graph

## Atualizacao

1. gere novo pacote
2. copie para o servidor sem apagar `.env`
3. rode novamente:

```powershell
docker compose -f docker-compose.prod.yml up -d --build
docker compose -f docker-compose.prod.yml exec app php artisan migrate --force
```

## Rollback

Rollback operacional simples:

1. mantenha o ultimo pacote validado salvo fora do repositório ativo
2. restaure o pacote anterior
3. rode:

```powershell
docker compose -f docker-compose.prod.yml up -d --build
```

Se a mudanca incluiu migration destrutiva, o rollback de banco precisa ser planejado separadamente antes da volta do codigo.

## Backup e restore

Antes de cada deploy com migracoes, mantenha um dump externo ao servidor Docker e registre o caminho do pacote de aplicacao que sera usado em caso de volta. O rollback de codigo nao desfaz mudanca de schema automaticamente.

Restore deve ser validado em ambiente descartavel antes do primeiro uso em producao. Para restaurar, pare `app`, `worker` e `scheduler`, recrie o banco alvo conforme a politica local e aplique o dump com `pg_restore` usando as credenciais do `.env` de producao.

## Limitacoes remanescentes

- o protocolo interno de `X-Request-Signature` continua sendo segredo estatico compartilhado, nao HMAC por payload
- TLS nao e terminado dentro do compose de producao; o recomendado e terminar TLS em proxy/rede corporativa externa ao stack
- `GET /api/sync-status` nao fica acessivel neste pacote minimo porque o consumidor `calendar_global` nao faz parte do escopo Home Office
- operacoes de escrita `home_office` continuam dependendo de worker, redis e credenciais validas do Microsoft Graph
