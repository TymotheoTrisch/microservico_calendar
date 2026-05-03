# Admin Panel interno

## Objetivo

Esta etapa cria a fundacao fisica do Admin Panel da Calendar Platform Enterprise:

- Admin API separada em `/api/admin/*`;
- frontend React/TypeScript/Vite isolado em `frontend/admin`;
- autenticacao administrativa temporaria por credencial bootstrap em `.env`;
- middleware e catalogo de permissoes admin;
- contratos iniciais para dashboard e health;
- telas placeholder para os modulos operacionais futuros.

## Backend

Rotas iniciais:

| Metodo | Rota | Protecao |
| --- | --- | --- |
| `POST` | `/api/admin/auth/login` | Publica apenas para login |
| `POST` | `/api/admin/auth/logout` | `admin.auth` |
| `GET` | `/api/admin/auth/me` | `admin.auth` |
| `GET` | `/api/admin/health` | `admin.auth` + `admin.health.read` |
| `GET` | `/api/admin/dashboard` | `admin.auth` + `admin.dashboard.read` |

Todas as respostas admin seguem:

```json
{
  "data": {},
  "meta": {
    "request_id": "uuid"
  }
}
```

Erros admin seguem:

```json
{
  "error": {
    "code": "admin.error_code",
    "message": "Mensagem clara.",
    "details": {}
  },
  "meta": {
    "request_id": "uuid"
  }
}
```

## Variaveis de ambiente

Adicionar nos ambientes onde o admin estiver habilitado:

```env
ADMIN_AUTH_ENABLED=true
ADMIN_BOOTSTRAP_EMAIL=admin@local
ADMIN_BOOTSTRAP_NAME="Calendar Admin"
ADMIN_BOOTSTRAP_PASSWORD_HASH=__GENERATE_WITH_PHP_ARTISAN_TINKER_HASH_MAKE__
ADMIN_TOKEN_SECRET=__SET_STRONG_ADMIN_TOKEN_SECRET__
ADMIN_TOKEN_TTL_MINUTES=480
ADMIN_BOOTSTRAP_ROLES=platform_admin
```

Gerar o hash sem gravar senha pura:

```bash
php artisan tinker
Hash::make('senha-forte-temporaria')
```

`ADMIN_TOKEN_SECRET` deve ser um segredo forte e independente dos tokens da Public Integration API.

## Frontend

Estrutura principal:

```text
frontend/admin/
  src/app/        providers e raiz da aplicacao
  src/routes/     rotas e ProtectedRoute
  src/layouts/    layout autenticado e layout de login
  src/pages/      telas roteaveis
  src/features/   espaco para modulos futuros
  src/shared/     componentes e utilitarios comuns
  src/api/        client HTTP tipado
  src/auth/       sessao local e permissoes
  src/types/      contratos TypeScript
  src/schemas/    schemas Zod
```

Rotas frontend:

- `/login`
- `/admin`
- `/admin/dashboard`
- `/admin/health`
- `/admin/events`
- `/admin/events/:id`
- `/admin/graph/accounts`
- `/admin/jobs`
- `/admin/audit-logs`

`/admin` redireciona para `/admin/dashboard`.

## Rodar localmente

Backend:

```bash
php artisan serve --host=0.0.0.0 --port=48080
```

Frontend:

```bash
cd frontend/admin
npm install
npm run dev
```

Configurar `frontend/admin/.env`:

```env
VITE_ADMIN_API_BASE_URL=http://localhost:48080/api/admin
```

## Decisoes desta fase

- O painel e separado de views PHP e consome a Admin API por HTTP.
- A autenticacao atual e temporaria para bootstrap interno, baseada em hash no `.env` e token assinado por `ADMIN_TOKEN_SECRET`.
- Logout ainda e local; revogacao server-side fica para a fase de storage de sessoes admin.
- Health nao executa chamada live ao Microsoft Graph nesta fase para evitar dependencia externa e vazamento de diagnostico sensivel.
- shadcn/ui nao foi instalado via CLI; foram criados primitives locais compativeis com a evolucao futura.

## Limitacoes e proximos passos

- Criar storage de sessoes/tokens administrativos revogaveis.
- Integrar SSO/Entra ID para autenticacao forte.
- Gerar tipos a partir de OpenAPI quando os contratos admin forem estabilizados.
- Implementar endpoints reais para eventos, Graph accounts, jobs e audit logs.
- Adicionar auditoria obrigatoria para acoes mutaveis futuras.
- Expandir permissoes por rota e por acao operacional.
