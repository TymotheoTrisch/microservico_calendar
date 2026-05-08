# Manual do Painel Administrativo

## 1. Objetivo

O painel administrativo e a superficie humana interna da Calendar Platform Enterprise. Ele existe para operacao, suporte, auditoria e diagnostico de producao sem exigir acesso manual ao banco e sem chamar Microsoft Graph ou Entra ID em telas de leitura.

O frontend administrativo consome somente `/api/admin/*`. Ele nao usa `/api/events`, `/api/sync*` nem fluxo `client_credentials` no navegador.

## 2. Como iniciar

Backend:

```powershell
docker compose up -d
docker compose exec -T app php artisan migrate --force
```

Frontend:

```powershell
cd frontend/admin
npm install
npm run dev -- --host 0.0.0.0 --port 5174
```

Variavel do frontend:

```env
VITE_ADMIN_API_BASE_URL=http://localhost:48080/api/admin
```

## 3. Login local, Microsoft Entra ID e bootstrap

O modo operacional atual aceita usuarios administrativos locais persistidos em `admin_users`, com `password_hash`, `status`, roles e permissoes em banco. Esses usuarios nao precisam de `entra_object_id` enquanto o SSO Microsoft Entra ID real nao estiver pronto. O SSO continua preparado: o frontend usa MSAL no navegador para obter token interativo do Entra, envia esse token para `POST /api/admin/auth/entra-login` e recebe um token opaco de sessao administrativa emitido pelo backend.

O token Entra bruto nao e persistido. A tabela `admin_sessions` guarda apenas `token_hash`, validade, revogacao e metadados operacionais.

Variaveis backend:

```env
ADMIN_AUTH_ENABLED=true
ADMIN_AUTH_DRIVER=entra
ADMIN_ENTRA_TENANT_ID=...
ADMIN_ENTRA_CLIENT_ID=...
ADMIN_ENTRA_EXPECTED_AUDIENCE=...
ADMIN_ENTRA_JWKS_CACHE_SECONDS=3600
ADMIN_SESSION_TTL_MINUTES=480
ADMIN_SESSION_REFRESH_GRACE_MINUTES=15
```

Variaveis frontend:

```env
VITE_ADMIN_API_BASE_URL=http://localhost:48080/api/admin
VITE_ADMIN_ENTRA_CLIENT_ID=...
VITE_ADMIN_ENTRA_TENANT_ID=...
VITE_ADMIN_ENTRA_AUTHORITY=https://login.microsoftonline.com/<tenant>
VITE_ADMIN_ENTRA_REDIRECT_URI=http://localhost:5174/login
VITE_ADMIN_ENTRA_SCOPE=api://calendar-admin-api/access_as_user
```

Bootstrap por `.env` permanece apenas para emergencia/primeira carga:

```env
ADMIN_AUTH_ENABLED=true
ADMIN_BOOTSTRAP_ENABLED=true
ADMIN_BOOTSTRAP_EMAIL=admin@local
ADMIN_BOOTSTRAP_NAME="Calendar Admin"
ADMIN_BOOTSTRAP_PASSWORD_HASH=...
ADMIN_BOOTSTRAP_ROLES=platform_admin
```

Mesmo o login bootstrap cria sessao persistida e revogavel em `admin_sessions`.

Primeira carga:

```powershell
docker compose exec -T app php artisan migrate --force
docker compose exec -T app php artisan admin:sync-roles
docker compose exec -T app php artisan admin:bootstrap-user --email=admin@empresa.com --name="Admin Empresa" --password="<senha-forte>" --role=platform_admin --active=1
docker compose exec -T app php artisan admin:list-users
```

Rotas locais de seguranca:

- `GET /api/admin/security/users`, `GET /api/admin/security/users/{id}`
- `POST /api/admin/security/users`, `PATCH /api/admin/security/users/{id}`
- `POST /api/admin/security/users/{id}/reset-password`
- `POST /api/admin/security/users/{id}/disable`, `POST /api/admin/security/users/{id}/enable`
- `GET /api/admin/security/roles`, `GET /api/admin/security/roles/{id}`
- `PATCH /api/admin/security/roles/{id}/permissions`
- `GET /api/admin/security/sessions`, `POST /api/admin/security/sessions/{id}/revoke`
- `POST /api/admin/auth/refresh`

O frontend armazena `expires_at`, renova a sessao antes de expirar e, em `401`, tenta refresh uma vez antes de limpar a sessao. Guardrails: nao e permitido desabilitar o ultimo `platform_admin` ativo nem remover sua ultima role `platform_admin`. Senhas e tokens nunca sao retornados pela API.

Quando `admin_users.must_change_password=true`, o login e `GET /api/admin/auth/me` retornam essa flag. O backend bloqueia rotas operacionais com `403` e codigo `PASSWORD_CHANGE_REQUIRED`, permitindo apenas `GET /api/admin/auth/me`, `POST /api/admin/auth/change-password`, `POST /api/admin/auth/logout` e refresh de sessao. A troca valida a senha atual, exige senha forte, impede reutilizar a senha atual, limpa a flag, atualiza `password_changed_at`, revoga outras sessoes do mesmo usuario e audita `admin_password_changed`.

Endpoint de troca obrigatoria:

```http
POST /api/admin/auth/change-password
```

Payload:

```json
{
  "current_password": "senha-atual",
  "new_password": "NovaSenha#123",
  "new_password_confirmation": "NovaSenha#123"
}
```

## 4. Permissoes administrativas

As rotas admin usam `admin.auth` e `admin.permission`.

Permissoes atuais:

- `admin.dashboard.read`
- `admin.health.read`
- `admin.events.read`
- `admin.events.inspect`
- `admin.events.reprocess`
- `admin.events.rehydrate`
- `admin.events.repair`
- `admin.graph.read`
- `admin.jobs.read`
- `admin.jobs.retry`
- `admin.audit.read`
- `admin.sync.read`
- `admin.sync.execute`
- `admin.tokens.manage`
- `admin.consumers.manage`
- `admin.users.manage`
- `admin.sessions.manage`
- `admin.security.read`

O papel `platform_admin` recebe todas. Papeis operacionais recebem subconjuntos definidos em `AdminPermissionCatalog`.

Roles padrao sincronizadas por `admin:sync-roles`:

- `platform_admin`
- `operations_viewer`
- `sync_operator`
- `security_admin`

## 5. Modulos disponiveis

### Dashboard operacional

Rota frontend: `/admin/dashboard`

API: `GET /api/admin/dashboard`

Mostra:

- status geral;
- total de eventos monitorados;
- jobs pendentes;
- jobs com falha;
- contas Graph;
- ultima sincronizacao.

### Health

Rota frontend: `/admin/health`

API: `GET /api/admin/health`

Mostra verificacoes locais:

- API;
- banco;
- fila;
- cache;
- configuracao Graph.

Nao executa chamada live ao Microsoft Graph.

### Eventos

Rota frontend: `/admin/events`

API: `GET /api/admin/events`

Filtros:

- `owner_email`;
- `source_system`;
- `status`;
- `publication_state`;
- `operation_state`;
- `team_code`;
- `sector_code`;
- intervalo de inicio;
- busca textual;
- incluir excluidos.

Uso principal: localizar eventos com falha, pendencia de publicacao, divergencia de link Graph ou dados organizacionais.

### Detalhe e telemetry de evento

Rota frontend: `/admin/events/{eventId}`

APIs:

- `GET /api/admin/events/{eventId}`
- `GET /api/admin/events/{eventId}/telemetry`

Mostra:

- evento base;
- publication;
- publication diagnostics;
- event link;
- ultimo sync job;
- ultimo integration error;
- ultimo audit log;
- timeline consolidada;
- recommended action.

Funciona para evento soft-deleted quando o registro ainda existe no banco.

### Sync status

Rota frontend: `/admin/sync-status`

API: `GET /api/admin/sync-status`

Mostra localmente:

- jobs pendentes;
- jobs com falha;
- ultimo job;
- status por conta;
- jobs reprocessaveis.

### Calendar Accounts / Graph Accounts

Rota frontend: `/admin/graph/accounts`

API: `GET /api/admin/calendar-accounts`

Mostra:

- owner email;
- source system;
- provider;
- status de sync;
- ultimo sync;
- team/sector snapshot;
- status de resolucao organizacional;
- ultimo job associado.

### Jobs e reprocessamento

Rota frontend: `/admin/jobs`

APIs:

- `GET /api/admin/jobs`
- `GET /api/admin/jobs/{syncJobId}`
- `POST /api/admin/jobs/{syncJobId}/reprocess`

Jobs com `status=failed` exibem acao de reprocessamento. A acao agenda novo job via pipeline existente e registra auditoria pelo servico de sync. Jobs `completed` ou `processing` nao sao reprocessados automaticamente para evitar duplicidade operacional.

A tela de detalhe do job mostra:

- payload sanitizado;
- erro sanitizado;
- evento relacionado, quando houver;
- conta relacionada, quando houver;
- erros de integracao;
- audit logs;
- timeline;
- acao recomendada.

### Reconciliação

Rota frontend: `/admin/reconciliation`

APIs:

- `GET /api/admin/reconciliation/summary`
- `GET /api/admin/reconciliation/alerts`
- `POST /api/admin/reconciliation/alerts/{id}/acknowledge`
- `GET /api/admin/reconciliation/findings`
- `GET /api/admin/reconciliation/findings/{id}`
- `POST /api/admin/reconciliation/events/{eventId}/analyze`
- `POST /api/admin/reconciliation/findings/{id}/run-action`
- `POST /api/admin/reconciliation/findings/{id}/ignore`

Permissoes:

- `admin.reconciliation.read`
- `admin.reconciliation.execute`
- `admin.reconciliation.ignore`

O modulo mostra cards executivos, alertas, status do scheduler, status de auto-repair, filtros rapidos e achados persistidos de consistencia operacional entre evento local, event_link, jobs, checkpoints e diagnostics. A tela de detalhe do evento tambem exibe uma secao **Reconciliação** dentro da telemetry.

Lifecycle:

- `open`
- `running_action`
- `resolved`
- `ignored`
- `failed_repair`
- `reopened`

O scheduler usa `calendar:reconcile-events --apply`, respeita `RECONCILIATION_BATCH_SIZE` e só executa auto-repair quando `RECONCILIATION_AUTO_REPAIR_ENABLED=true`.

Acoes seguras:

- reprocessar job falho;
- criar job de reidratacao;
- executar sync range no periodo do evento;
- marcar revisao manual;
- recalcular diagnostics localmente.

Acoes proibidas nesta fase:

- recriar evento no Graph sem link confiavel;
- sobrescrever evento local com dados Graph sem correlacao segura;
- usar `external_reference` como fallback para mutacao Graph;
- deletar no Graph sem link ativo;
- apagar dados locais para mascarar divergencia.

### Acoes em Calendar Accounts

Rota frontend: `/admin/graph/accounts`

APIs:

- `POST /api/admin/calendar-accounts/{id}/sync-full`
- `POST /api/admin/calendar-accounts/{id}/sync-incremental`
- `POST /api/admin/calendar-accounts/{id}/sync-range`
- `POST /api/admin/calendar-accounts/{id}/recover`

Permissao: `admin.sync.execute`.

Quando usar:

- **Sincronizacao incremental**: primeira tentativa para atualizar uma conta ja sincronizada.
- **Sincronizacao completa**: quando checkpoints ou historico local indicarem divergencia ampla.
- **Sincronizar intervalo**: quando o suporte sabe o periodo exato do problema.
- **Recuperar conta**: quando a conta ficou presa por rate limit local ou jobs stale; a acao nao substitui um sync posterior.

Todas as acoes retornam `sync_job_id` quando criam/reutilizam job, `status`, `request_id` e `next_step`.

### Acoes operacionais de evento

Rota frontend: `/admin/events/{eventId}`

APIs:

- `POST /api/admin/events/{eventId}/reprocess`
- `POST /api/admin/events/{eventId}/rehydrate`
- `POST /api/admin/events/{eventId}/repair-publication`

Permissoes:

- `admin.events.reprocess`
- `admin.events.rehydrate`
- `admin.events.repair`

Regras:

- **Reprocessar operacao falha** localiza o ultimo job falho do evento e usa o pipeline de reprocessamento existente.
- **Reidratar dados** cria job administrativo para buscar dados incompletos pelo worker, sem chamada Graph direta na tela.
- **Reparar publicacao** nao recria eventos no Graph de forma cega. Quando o reparo nao for seguro, retorna `422` com orientacao operacional e registra auditoria.

### Integration Errors

Rota frontend: `/admin/integration-errors`

API: `GET /api/admin/integration-errors`

Mostra erros locais de integracao, mensagens sanitizadas e payload mascarado. Tokens, secrets e headers sensiveis nao devem aparecer.

### Audit Logs

Rota frontend: `/admin/audit-logs`

API: `GET /api/admin/audit-logs`

Mostra:

- request_id;
- correlation_id;
- source_system;
- operation_type;
- entity_type/entity_id;
- provider;
- status;
- duracao;
- erro;
- metadata sanitizada.

### Consumers e grants

Rota frontend: `/admin/consumers`

API: `GET /api/admin/consumers`

Mostra leitura dos consumers persistidos:

- consumer_id;
- entra_app_id;
- source_system;
- enabled;
- allow_all_accounts;
- scopes;
- operations;
- grants.

Gestao mutavel via painel ainda nao existe; use `php artisan consumers:sync-from-config --apply` para bootstrap.

### Organizacao/equipes/setores

Rota frontend: `/admin/organization`

API: `GET /api/admin/organization`

Mostra equipes e setores presentes nos snapshots locais de `calendar_accounts`, com contagem de contas por grupo e resumo de resolucao.

### Configuracao Entra

Rota frontend: `/admin/entra`

API: `GET /api/admin/entra-configuration`

Mostra apenas informacoes sanitizadas:

- se tenant esta configurado;
- se audience JWT esta configurada;
- cache JWKS;
- se client Graph esta configurado;
- regras de classificacao organizacional;
- indicador explicito de que segredos nao sao exibidos.

### Seguranca administrativa

APIs:

- `GET /api/admin/security/users`
- `GET /api/admin/security/sessions`
- `GET /api/admin/security/roles`

Essas rotas exigem `admin.security.read`. Elas retornam usuarios, sessoes e roles locais sem expor tokens, hashes ou segredos.

## 6. Como diagnosticar evento com falha

1. Abra `/admin/events`.
2. Filtre por `operation_state=failed` ou `publication_state=failed`.
3. Abra o detalhe do evento.
4. Verifique `publication_diagnostics`.
5. Na aba/area de telemetry, veja timeline, jobs, erros e audit logs.
6. Se o `recommended_action` for `reprocess_failed_job`, abra `/admin/jobs` e reprocessse o job correspondente.
7. Se o problema indicar link Graph ausente, trate como reparo operacional antes de excluir ou sobrescrever dados.

## 7. Como validar integracao Graph

Pelo painel:

- use Health para verificar configuracao local;
- use Calendar Accounts para confirmar `last_synced_at`;
- use Jobs para acompanhar full/incremental/range;
- use Integration Errors para confirmar falhas Graph;
- use Organization para validar snapshots de equipe/setor.

O painel nao chama Graph diretamente. Ele diagnostica o estado local produzido pelos workers.

## 8. Cuidados de seguranca

- Nunca expor `Authorization`, bearer token, client secret, assinatura ou JWKS bruto no painel.
- Nao colocar segredos no frontend.
- Nao usar client_credentials no navegador.
- Nao consumir rotas `/api/events` ou `/api/sync*` pelo frontend admin.
- Toda rota admin sensivel deve exigir `admin.auth` e permissao explicita.
- Reprocessamento de job deve ficar restrito a `admin.jobs.retry`.

## 9. Erros comuns

### "Nao foi possivel comunicar com a Admin API"

Verifique:

- `frontend/admin/.env` com `VITE_ADMIN_API_BASE_URL=http://localhost:48080/api/admin`;
- backend em `http://localhost:48080`;
- CORS;
- se o Vite foi reiniciado apos alterar `.env`.

### Credenciais bootstrap invalidas

Verifique `ADMIN_BOOTSTRAP_EMAIL` e se a senha usada corresponde ao hash `ADMIN_BOOTSTRAP_PASSWORD_HASH`.

### Login Microsoft retorna 401

Verifique:

- `ADMIN_ENTRA_TENANT_ID`;
- `ADMIN_ENTRA_CLIENT_ID`;
- `ADMIN_ENTRA_EXPECTED_AUDIENCE`;
- redirect URI configurada no App Registration;
- scope usado por `VITE_ADMIN_ENTRA_SCOPE`;
- se o usuario existe em `admin_users` e esta `active`.

### Tela vazia

Pode ser ausencia real de dados locais. As telas de leitura nao executam bootstrap, sync ou chamada Graph.

## 10. Limitacoes atuais

- CRUD mutavel de usuarios/roles/sessoes ainda nao existe no painel.
- Consumers/grants sao read-only no painel.
- Configuracao Entra e read-only e sanitizada.
- Jobs possuem detalhe dedicado, timeline, payload sanitizado e reprocessamento controlado.
- Acoes de sync por conta e reidratacao de evento dependem do worker; em ambiente local com fila `sync`, a execucao pode ocorrer imediatamente.
- Nao ha CRUD HTTP admin para consumers, grants ou usuarios administrativos.

## 11. Proximos passos

1. CRUD admin de usuarios, roles e sessoes.
2. CRUD admin de consumers e grants com auditoria.
4. Detalhe de job com timeline propria.
5. Acoes administrativas avancadas para sync full/range por conta.
6. Exportacao de diagnostico sanitizado para suporte.
