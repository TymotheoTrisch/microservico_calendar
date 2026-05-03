# Admin Phase 1 Modules

## Objetivo da fase

Entregar o primeiro painel administrativo operacional da Calendar Platform Enterprise, com Admin API dedicada, frontend interno e governanca de seguranca/auditoria.

## 1. Login administrativo

Finalidade:

- autenticar usuario interno;
- preparar base para SSO/Entra ID;
- carregar permissoes do actor.

Endpoints previstos:

- `POST /api/admin/auth/login`
- `POST /api/admin/auth/logout`
- `GET /api/admin/auth/me`

Permissoes:

- login exige credencial valida;
- `me` exige sessao valida.

Dados exibidos:

- nome;
- email;
- roles/premissoes;
- status de sessao.

Utilidade operacional:

- garante acesso rastreavel ao painel.

## 2. Dashboard operacional

Finalidade:

- dar visao rapida da saude operacional.

Endpoints previstos:

- `GET /api/admin/dashboard/summary`

Permissao:

- `admin.dashboard.read`

Dados exibidos:

- jobs por status;
- eventos com diagnostics pending/failed;
- contas Graph com erro;
- ultimas falhas;
- volume de operacoes recentes.

Utilidade:

- reduzir tempo de triagem.

## 3. Health monitor

Finalidade:

- verificar aplicacao e dependencias.

Endpoints previstos:

- `GET /api/admin/health`
- `GET /api/admin/health/dependencies`

Permissao:

- `admin.health.read`

Dados exibidos:

- banco;
- filas/jobs;
- storage/logs;
- configuracoes essenciais;
- status de dependencias externas sem expor secrets.

Utilidade:

- diferenciar falha de infraestrutura de falha de dominio.

## 4. Event inspection

Finalidade:

- investigar evento especifico de forma operacional.

Endpoints previstos:

- `GET /api/admin/events`
- `GET /api/admin/events/{id}`
- `GET /api/admin/events/{id}/diagnostics`

Permissoes:

- `admin.events.read`
- `admin.events.diagnostics.read`

Dados exibidos:

- evento local;
- source system;
- status;
- attendees/organizer quando permitido;
- read model;
- event link;
- jobs relacionados;
- publication diagnostics.

Utilidade:

- explicar divergencias local/Graph e estados pendentes/falhos.

## 5. Graph accounts

Finalidade:

- acompanhar mailboxes/contas Graph.

Endpoints previstos:

- `GET /api/admin/graph/accounts`
- `GET /api/admin/graph/accounts/{id}`

Permissao:

- `admin.accounts.read`

Dados exibidos:

- owner email mascarado conforme permissao;
- status de sync;
- checkpoint;
- ultima falha;
- ultimos jobs.

Utilidade:

- diagnosticar problemas por conta.

## 6. Sync status

Finalidade:

- visualizar estado de sincronizacao.

Endpoints previstos:

- `GET /api/admin/sync/status`
- `POST /api/admin/sync/accounts/{id}/range`

Permissoes:

- `admin.sync.read`
- `admin.sync.trigger`

Dados exibidos:

- checkpoints;
- jobs ativos;
- ranges recentes;
- resultado de ultima execucao.

Utilidade:

- controlar sincronizacao sem acesso direto ao servidor.

## 7. Jobs monitor

Finalidade:

- listar, filtrar e inspecionar jobs.

Endpoints previstos:

- `GET /api/admin/jobs`
- `GET /api/admin/jobs/{id}`

Permissao:

- `admin.jobs.read`

Dados exibidos:

- tipo;
- status;
- tentativas;
- payload seguro;
- erro normalizado;
- timestamps;
- entidade relacionada;
- correlation id.

Utilidade:

- entender fila operacional e falhas.

## 8. Retry actions

Finalidade:

- permitir reexecucao controlada de jobs elegiveis.

Endpoints previstos:

- `POST /api/admin/jobs/{id}/retry`
- `POST /api/admin/jobs/{id}/reprocess`

Permissoes:

- `admin.jobs.retry`
- `admin.jobs.reprocess`

Dados exibidos:

- job original;
- novo job criado;
- request/correlation id;
- resultado da acao.

Utilidade:

- corrigir falhas operacionais sem scripts manuais.

Auditoria:

- obrigatoria.

## 9. Audit logs

Finalidade:

- consultar historico de acoes administrativas.

Endpoints previstos:

- `GET /api/admin/audit-logs`

Permissao:

- `admin.audit.read`

Dados exibidos:

- actor;
- action;
- entity;
- result;
- before/after quando permitido;
- ip;
- user_agent;
- permission_used;
- request_id;
- correlation_id;
- timestamp.

Utilidade:

- cumprir governanca, investigar incidentes e sustentar suporte.

## Regra da fase

Fase 1 deve priorizar visibilidade operacional e seguranca. Acoes destrutivas ou de gestao de tokens ficam para fases futuras, exceto retry/reprocessamento controlado.
