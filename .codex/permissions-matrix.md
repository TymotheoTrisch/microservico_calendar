# Permissions Matrix

## Objetivo

Definir matriz inicial de permissoes administrativas. Roles sao presets operacionais; a decisao de backend deve ser por permissao explicita.

## Permissoes iniciais

| Permission | Finalidade |
| --- | --- |
| `admin.dashboard.read` | Ver resumo operacional. |
| `admin.health.read` | Ver saude da aplicacao e dependencias. |
| `admin.events.read` | Listar e consultar eventos no contexto admin. |
| `admin.events.diagnostics.read` | Ver diagnostics, links e jobs relacionados. |
| `admin.accounts.read` | Ver contas Graph e estado de sync. |
| `admin.sync.read` | Ver status de sincronizacao. |
| `admin.sync.trigger` | Disparar sync manual controlado. |
| `admin.jobs.read` | Listar e inspecionar jobs. |
| `admin.jobs.retry` | Reexecutar job elegivel. |
| `admin.jobs.reprocess` | Criar reprocessamento operacional. |
| `admin.audit.read` | Consultar audit logs. |
| `admin.consumers.read` | Futuro: consultar consumers/tokens. |
| `admin.consumers.manage` | Futuro: criar, revogar ou rotacionar tokens. |
| `admin.permissions.manage` | Futuro: gerir permissoes administrativas. |

## Roles sugeridas

| Role | Permissoes |
| --- | --- |
| `platform_admin` | Todas as permissoes. |
| `operations_admin` | Dashboard, health, events, diagnostics, accounts, sync, jobs, retry, reprocess, audit read. |
| `support_analyst` | Dashboard, health, events, diagnostics, accounts read, sync read, jobs read, audit read limitado. |
| `auditor` | Audit read, events read limitado, jobs read limitado. |
| `developer_observer` | Health, dashboard e diagnosticos nao sensiveis. |

## Matriz por modulo fase 1

| Modulo | Read | Action |
| --- | --- | --- |
| Login administrativo | autenticacao valida | logout/session management |
| Dashboard operacional | `admin.dashboard.read` | none |
| Health monitor | `admin.health.read` | none |
| Event inspection | `admin.events.read` | none |
| Event diagnostics | `admin.events.diagnostics.read` | none |
| Graph accounts | `admin.accounts.read` | future action by explicit permission |
| Sync status | `admin.sync.read` | `admin.sync.trigger` |
| Jobs monitor | `admin.jobs.read` | `admin.jobs.retry`, `admin.jobs.reprocess` |
| Audit logs | `admin.audit.read` | none |

## Regras

- Nenhuma rota admin sem permissao.
- Roles nao devem ser hardcoded como unica regra de seguranca.
- Frontend pode esconder botoes sem permissao, mas backend deve bloquear.
- Acoes com `Action` devem gerar audit log.
- Permissoes futuras precisam ser adicionadas ao OpenAPI/documentacao quando expostas.
