# Deploy

## Preparacao Do Servidor

1. Instalar Docker, Docker Compose e Git.
2. Configurar DNS ou IP fixo.
3. Preparar TLS/proxy.
4. Clonar o repositorio.
5. Criar `.env` real a partir de `.env.production.example`.
6. Gerar `APP_KEY`.
7. Definir senhas fortes de PostgreSQL e Redis.
8. Configurar Microsoft Graph e Microsoft Entra.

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

Depois execute o smoke test descrito em [OPERATIONS.md](OPERATIONS.md).

## Rollback

```bash
docker compose stop worker scheduler
git checkout <commit-anterior>
docker compose build
docker compose up -d app worker scheduler nginx
docker compose exec app php artisan queue:restart
```

Se houve mudanca destrutiva de dados, restaure o backup validado antes de subir a versao anterior.
