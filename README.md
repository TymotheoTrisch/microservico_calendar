# Calendar Integration Service

Microservico empresarial para integracao de eventos e calendarios. A plataforma recebe eventos canonicos de sistemas externos, controla consumers e credenciais, publica operacoes no Microsoft Graph de forma assincrona, mantem leitura local, registra auditoria e oferece painel administrativo para suporte operacional.

## Capacidades Principais

- Eventos genericos com `source_system`, `show_as`, `is_all_day`, `metadata` e links de provider.
- Cadastro de consumers externos, credenciais locais, grants, scopes e operations.
- Sincronizacao assincrona com Microsoft Graph por workers e jobs persistidos.
- Painel administrativo React para suporte, seguranca, consumers, contas, eventos, jobs, auditoria e reconciliacao.
- Auditoria, telemetria operacional, integration errors e diagnosticos de publicacao.
- Reprocessamento de jobs e reconciliacao de divergencias entre banco local, jobs e provider.
- Stack Docker Compose com API, Nginx, PostgreSQL, Redis, worker e scheduler.

## Stack

- Backend: PHP 8.4, Laravel 12, Microsoft Graph SDK/Kiota.
- Banco e filas: PostgreSQL 17, Redis 7.
- Frontend admin: React 18, TypeScript, Vite, TanStack Query, Axios, Zod, Tailwind CSS.
- Runtime: Docker Compose, Nginx, PHP-FPM, worker e scheduler separados.

## Documentacao

A documentacao foi consolidada em poucos arquivos grandes para facilitar
manutencao e leitura sem perder a referencia tecnica detalhada.

Ordem recomendada de leitura:

1. [Arquitetura](docs/ARCHITECTURE.md)
2. [Funcionalidades tecnicas](docs/FUNCTIONALITIES.md)
3. [Seguranca](docs/SECURITY.md)
4. [Integracao externa](docs/INTEGRATION_GUIDE.md)
5. [Painel admin](docs/ADMIN_PANEL.md)
6. [Deploy e operacao](docs/DEPLOYMENT.md)

- [Arquitetura](docs/ARCHITECTURE.md)
- [Seguranca](docs/SECURITY.md)
- [Funcionalidades tecnicas](docs/FUNCTIONALITIES.md)
- [Deploy e operacao](docs/DEPLOYMENT.md)
- [Integracao externa](docs/INTEGRATION_GUIDE.md)
- [Painel admin](docs/ADMIN_PANEL.md)
- [OpenAPI](docs/api/openapi.yaml)

Para instalar ou atualizar no servidor a partir do Git, use o guia de
[Deploy e operacao](docs/DEPLOYMENT.md).

## Comandos Rapidos

```bash
docker compose build
docker compose up -d
docker compose exec -T app php artisan migrate --force
docker compose exec -T app php artisan test
docker compose exec -T app php artisan route:list --path=api/admin
docker compose exec -T app composer validate --strict
```

Frontend admin:

```bash
cd frontend/admin
npm.cmd run lint
npm.cmd run build
npm.cmd run test
```

Cache de producao:

```bash
docker compose run --rm app php artisan optimize:clear
docker compose run --rm app php artisan config:cache
docker compose run --rm app php artisan route:cache
```

Logs:

```bash
docker compose logs -f app
docker compose logs -f worker
docker compose logs -f scheduler
docker compose logs -f nginx
docker compose logs -f postgres
docker compose logs -f redis
```

Nao execute `php artisan view:cache`: este projeto nao possui `resources/views`.
