# Operacao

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
