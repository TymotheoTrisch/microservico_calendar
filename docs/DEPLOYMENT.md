# Deploy e operacao

Guia para instalar, atualizar e operar a Calendar Platform Enterprise em
desenvolvimento e producao.

## Ordem de leitura

1. `README.md`: visao geral e comandos rapidos.
2. `docs/ARCHITECTURE.md`: arquitetura e responsabilidades.
3. `docs/SECURITY.md`: autenticacao, autorizacao e dados sensiveis.
4. `docs/INTEGRATION_GUIDE.md`: contrato da API externa.
5. Este arquivo: deploy, runtime, operacao e rollback.

## Ambientes

### Desenvolvimento

Use `docker-compose.yml`. Esse ambiente prioriza produtividade:

- build target `development`;
- bind mount do codigo local em `/var/www/html`;
- `APP_ENV=local`;
- `APP_DEBUG=true`;
- reload por arquivo local;
- pgAdmin opcional;
- Composer e dependencias de desenvolvimento disponiveis.

Esse modo nao representa latencia de producao. Bind mount em Windows/Docker pode
aumentar bastante o tempo de bootstrap PHP/Laravel.

### Producao

Use `docker-compose.prod.yml` ou `docker-compose.calendar-global.prod.yml`.
Esse ambiente prioriza performance e previsibilidade:

- build target `production`;
- codigo embutido na imagem;
- sem bind mount do projeto inteiro;
- volume apenas para `storage`;
- `APP_ENV=production`;
- `APP_DEBUG=false`;
- `CACHE_STORE=redis`;
- `QUEUE_CONNECTION=redis`;
- `SESSION_DRIVER=redis`;
- `config:cache` e `route:cache` ativos;
- OPcache ativo com `opcache.validate_timestamps=Off`;
- app, worker, scheduler, nginx, PostgreSQL e Redis em servicos separados.

Nao execute `php artisan view:cache`: o projeto nao possui `resources/views`.

## Preparacao do servidor

1. Instale Docker, Docker Compose e Git.
2. Configure DNS/IP fixo e TLS no proxy de borda.
3. Clone o repositorio.
4. Crie o `.env` real a partir do exemplo de producao aplicavel.
5. Gere `APP_KEY`.
6. Configure senhas fortes para PostgreSQL e Redis.
7. Configure Microsoft Graph, Microsoft Entra e variaveis administrativas.

```bash
git clone https://github.com/TymotheoTrisch/microservico_calendar.git calendar-integration-service
cd calendar-integration-service
git checkout main
```

## Variaveis essenciais de producao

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
REDIS_PASSWORD=...
CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis

ADMIN_OPERATIONAL_TOKEN_TEST_ENABLED=false
ADMIN_OPERATIONAL_TOKEN_TEST_BLOCKED_ENVIRONMENTS=production
```

Nao deixe secrets, tokens, certificados ou senhas versionados no repositorio.

## Primeiro deploy

```bash
docker compose -f docker-compose.prod.yml build
docker compose -f docker-compose.prod.yml up -d postgres redis
docker compose -f docker-compose.prod.yml run --rm app php artisan migrate --force
docker compose -f docker-compose.prod.yml run --rm app php artisan optimize:clear
docker compose -f docker-compose.prod.yml run --rm app php artisan config:cache
docker compose -f docker-compose.prod.yml run --rm app php artisan route:cache
docker compose -f docker-compose.prod.yml up -d app worker scheduler nginx
docker compose -f docker-compose.prod.yml exec app php artisan queue:restart
docker compose -f docker-compose.prod.yml ps
```

Para o compose Calendar Global, troque `docker-compose.prod.yml` por
`docker-compose.calendar-global.prod.yml` e use o arquivo `.env` correspondente.

## Atualizacao

```bash
git fetch --all --prune
git checkout main
git pull --ff-only
docker compose -f docker-compose.prod.yml build
docker compose -f docker-compose.prod.yml up -d postgres redis
docker compose -f docker-compose.prod.yml run --rm app php artisan migrate --force
docker compose -f docker-compose.prod.yml run --rm app php artisan optimize:clear
docker compose -f docker-compose.prod.yml run --rm app php artisan config:cache
docker compose -f docker-compose.prod.yml run --rm app php artisan route:cache
docker compose -f docker-compose.prod.yml up -d app worker scheduler nginx
docker compose -f docker-compose.prod.yml exec app php artisan queue:restart
```

## Validacao pos-deploy

```bash
docker compose -f docker-compose.prod.yml exec -T app php artisan about
docker compose -f docker-compose.prod.yml exec -T app php -i | grep -i "opcache.enable"
docker compose -f docker-compose.prod.yml exec -T app php -i | grep -i "opcache.validate_timestamps"
docker compose -f docker-compose.prod.yml exec -T app php -m | grep -i xdebug
docker compose -f docker-compose.prod.yml exec -T app php artisan route:list --path=api/admin
docker compose -f docker-compose.prod.yml logs --tail=200 app
docker compose -f docker-compose.prod.yml logs --tail=200 worker
curl http://localhost:48080/swagger/openapi.yaml
```

Esperado:

- environment `production`;
- debug `OFF`;
- config e routes em cache;
- cache, queue e session usando Redis;
- OPcache ativo;
- `opcache.validate_timestamps=Off`;
- Xdebug ausente.
- Swagger de producao disponivel em `/swagger/`, servindo o contrato operacional
  publico sem rotas `/api/admin/*`.

## Smoke test

1. Abrir health/readiness.
2. Fazer login admin.
3. Listar dashboard, eventos, contas, jobs e erros.
4. Criar ou validar consumer e credencial.
5. Emitir token operacional.
6. Consultar `/api/auth/me`.
7. Consultar `/api/calendar-view`.
8. Consultar `/api/events` e detalhe de evento.
9. Consultar `/api/sync-status`.
10. Verificar logs sem token, secret, hash sensivel ou payload bruto externo.

## Operacao diaria

### Logs

```bash
docker compose -f docker-compose.prod.yml logs -f app
docker compose -f docker-compose.prod.yml logs -f worker
docker compose -f docker-compose.prod.yml logs -f scheduler
docker compose -f docker-compose.prod.yml logs -f nginx
docker compose -f docker-compose.prod.yml logs -f postgres
docker compose -f docker-compose.prod.yml logs -f redis
```

### Workers

O worker deve rodar separado do app:

```bash
php artisan queue:work redis --queue=sync,default --sleep=1 --tries=5 --backoff=5
```

### Scheduler

O scheduler deve rodar separado:

```bash
php artisan schedule:work
```

### Backup

```bash
docker compose -f docker-compose.prod.yml exec -T postgres sh -lc 'pg_dump -U "$POSTGRES_USER" -Fc -f /tmp/backup_pre_deploy.dump "$POSTGRES_DB"'
docker compose -f docker-compose.prod.yml cp postgres:/tmp/backup_pre_deploy.dump ./backup_pre_deploy.dump
```

### Restore de validacao

```bash
docker compose -f docker-compose.prod.yml exec -T postgres sh -lc 'dropdb -U "$POSTGRES_USER" --if-exists restore_validation && createdb -U "$POSTGRES_USER" restore_validation && pg_restore -U "$POSTGRES_USER" -d restore_validation /tmp/backup_pre_deploy.dump'
```

## Rollback

1. Pause a entrada de trafego quando possivel.
2. Pare `worker` e `scheduler`.
3. Volte para o commit ou imagem anterior.
4. Restaure backup se houve mudanca destrutiva de schema ou dados.
5. Suba `app`, `worker`, `scheduler` e `nginx`.
6. Rode smoke test.
7. Execute `php artisan queue:restart`.

```bash
docker compose -f docker-compose.prod.yml stop worker scheduler
git checkout <commit-anterior>
docker compose -f docker-compose.prod.yml build
docker compose -f docker-compose.prod.yml up -d app worker scheduler nginx
docker compose -f docker-compose.prod.yml exec app php artisan queue:restart
```

## Desenvolvimento local

```powershell
docker compose up -d --build
docker compose exec -T app php artisan migrate --force
docker compose ps
```

Health checks:

```powershell
curl http://localhost:48080/api/health/live
curl http://localhost:48080/api/health/ready
```

Swagger local:

```text
http://localhost:48080/swagger
```

pgAdmin local, quando necessario:

```powershell
docker compose up -d pgadmin
```

```text
http://localhost:5050
```

## Testes

Backend em desenvolvimento:

```powershell
docker compose exec -T app vendor/bin/phpunit
docker compose exec -T app php artisan route:list --path=api/admin
```

Frontend admin:

```powershell
cd frontend/admin
npm.cmd run lint
npm.cmd run build
npm.cmd run test
```

OpenAPI:

```powershell
npx.cmd --yes @apidevtools/swagger-cli validate docs/api/openapi.yaml
```

## Troubleshooting

### API lenta em desenvolvimento

Confirme se a medicao esta sendo feita no compose de producao antes de concluir
que ha gargalo de query. O ambiente local usa bind mount e `APP_DEBUG=true`,
entao pode ser muito mais lento que a imagem production-like.

### Evento nao aparece no Graph

Verifique se o worker esta ativo, se ha job pendente/falho em `/api/sync-status`
e se a conta existe no tenant Microsoft configurado.

### Horario diferente do esperado

Envie `starts_at` e `ends_at` com offset explicito e `timezone`, por exemplo
`2026-04-10T09:00:00-03:00` com `America/Sao_Paulo`.

### Senha do PostgreSQL mudou depois do volume local

Atualize a senha do usuario no banco existente ou recrie o volume local de
desenvolvimento.
