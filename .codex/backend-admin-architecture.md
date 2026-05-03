# Backend Admin Architecture

## Objetivo

A Admin Internal API deve fornecer operacao, suporte, diagnostico e auditoria para a plataforma sem reutilizar indevidamente contratos ou permissoes da Public Integration API.

## Prefixo e namespace

Rotas administrativas devem usar:

```text
/api/admin/*
```

Namespaces oficiais:

```text
app/Http/Controllers/Admin/
app/Application/Admin/
app/Domain/Admin/
app/Infrastructure/Admin/
```

## Camadas

### Controllers

Local: `app/Http/Controllers/Admin/`

Responsabilidades:

- receber request HTTP;
- aplicar Form Requests ou validacao equivalente;
- exigir middleware de autenticacao admin;
- delegar para application services;
- formatar responses admin padronizadas;
- nao conter regra de negocio operacional.

### DTOs

Local sugerido: `app/Application/Admin/*/DTO/`

Responsabilidades:

- representar entrada e saida de casos de uso admin;
- evitar arrays soltos em services;
- manter tipagem clara entre controller e application.

### Query Services

Local sugerido: `app/Application/Admin/*/Queries/`

Responsabilidades:

- montar consultas para dashboards, health, jobs, eventos e audit logs;
- usar repositories/read models;
- nao executar acoes mutaveis;
- evitar chamadas Graph em tempo real por padrao.

### Action Services

Local sugerido: `app/Application/Admin/*/Actions/`

Responsabilidades:

- executar retry, reprocessamento, sync manual e operacoes sensiveis;
- validar permissao e estado operacional;
- criar jobs quando necessario;
- registrar auditoria;
- retornar resultado rastreavel.

### Policies

Local: `app/Domain/Admin/`

Responsabilidades:

- declarar permissoes necessarias;
- verificar capacidade do actor;
- bloquear acoes ambiguas;
- manter regra de autorizacao fora do controller.

### Repositories

Local: `app/Infrastructure/Admin/`

Responsabilidades:

- consultas persistentes para eventos, contas, jobs, audit logs e diagnosticos;
- encapsular detalhes SQL/Eloquent;
- evitar vazamento de modelo interno para controller.

### Audit Services

Podem viver em `app/Application/Admin/Audit/` e `app/Infrastructure/Admin/Audit/`.

Responsabilidades:

- registrar actor, action, entity, result, before/after, ip, user_agent e permission_used;
- correlacionar com `request_id` e `correlation_id`;
- garantir que falhas de auditoria sejam tratadas conforme criticidade.

## Endpoints previstos

- `GET /api/admin/dashboard/summary`
- `GET /api/admin/health`
- `GET /api/admin/health/dependencies`
- `GET /api/admin/events`
- `GET /api/admin/events/{id}`
- `GET /api/admin/events/{id}/diagnostics`
- `GET /api/admin/graph/accounts`
- `GET /api/admin/graph/accounts/{id}`
- `GET /api/admin/sync/status`
- `POST /api/admin/sync/accounts/{id}/range`
- `GET /api/admin/jobs`
- `GET /api/admin/jobs/{id}`
- `POST /api/admin/jobs/{id}/retry`
- `GET /api/admin/audit-logs`

Os nomes exatos devem ser confirmados em OpenAPI ao implementar.

## Regras

- Admin API nao chama permissao publica.
- Admin API nao retorna segredo bruto.
- Toda acao sensivel gera audit log.
- Toda response inclui `meta.request_id`.
- Operacoes longas criam job, nao bloqueiam request sem necessidade.
