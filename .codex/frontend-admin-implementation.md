# Frontend Admin Implementation - Phase 1

## Implementado

- Aplicacao React + TypeScript + Vite em `frontend/admin`.
- React Router com `/login` e rotas `/admin/*`.
- `ProtectedRoute` baseado em token administrativo local.
- TanStack Query para server state inicial.
- Zod para validar respostas de login, dashboard e health.
- Client HTTP Axios com `VITE_ADMIN_API_BASE_URL`, timeout, Bearer token e normalizacao de erro com `request_id`.
- Layout administrativo com sidebar, header, usuario autenticado e logout.
- Dashboard e Health consumindo a Admin API.
- Placeholders estruturados para Eventos, Detalhe de Evento, Graph Accounts, Jobs e Audit Logs.

## Contrato consumido

- `POST /api/admin/auth/login`
- `POST /api/admin/auth/logout`
- `GET /api/admin/auth/me`
- `GET /api/admin/dashboard`
- `GET /api/admin/health`

## Estrutura para evolucao

- `src/features/*` fica reservado para componentes, hooks e regras por modulo.
- `src/shared/components/ui` contem primitives locais; pode receber shadcn/ui formal em etapa posterior.
- `src/auth/permissions.ts` centraliza `hasPermission(permission)`.
- `src/schemas` protege a fronteira com a API enquanto a geracao OpenAPI ainda nao existe.

## Fora de escopo nesta fase

- Calendario visual Outlook.
- Widget externo, iframe ou SDK.
- Criacao/edicao real de eventos.
- Retry real de jobs.
- SSO/Entra ID.
- Gestao completa de tenants, tokens ou consumers.
