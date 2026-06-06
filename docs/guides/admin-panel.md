# Manual do Painel Administrativo

## 1. Objetivo

O painel administrativo e a superficie humana interna da Calendar Platform Enterprise. Ele existe para operacao, suporte, auditoria e diagnostico de producao sem exigir acesso manual ao banco e sem chamar Microsoft Graph ou Entra ID em telas de leitura.

O frontend administrativo consome somente `/api/admin/*`. Ele nao usa `/api/events`, `/api/sync*` nem fluxo `client_credentials` no navegador.

A excecao controlada e a ferramenta de teste em `/admin/security/operational-token-test`. Ela chama o fluxo publico real `/api/auth/token` e `/api/auth/me` para validar `trusted_application_user`; nao cria uma rota administrativa privilegiada nem ignora a credencial local da integracao.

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
VITE_ADMIN_DISPLAY_TIMEZONE=America/Sao_Paulo
```

### Estrutura do frontend

- `src/api`: acesso tipado a Admin API e ao teste de token operacional.
- `src/auth`: sessao administrativa, MSAL e verificacao de permissoes.
- `src/pages`: telas roteaveis do painel.
- `src/features`: componentes de dominio compartilhados entre telas.
- `src/shared`: componentes visuais, formatadores e utilitarios comuns.
- `src/routes`: declaracao e protecao das rotas.

O frontend nao deve conter regra de autorizacao definitiva. O painel pode
ocultar ou desabilitar acoes por ergonomia, mas o backend sempre revalida
permissoes e escopo.

## Timezone operacional

O painel diferencia timestamps operacionais de horários funcionais de eventos.

Timestamps operacionais de jobs, sync, auditoria, erros de integração, reconciliação, sessões administrativas, health e métricas saem da Admin API em ISO8601 UTC com `Z`. O frontend converte esses valores para o timezone de exibição configurado por `VITE_ADMIN_DISPLAY_TIMEZONE`, com padrão `America/Sao_Paulo`.

Horários funcionais de calendário não entram nessa regra: `starts_at`, `ends_at`, `timezone`, recorrência, payload Microsoft Graph e timezones originais do Graph continuam seguindo a semântica do evento.

No backend local com PostgreSQL, mantenha `DB_TIMEZONE=America/Sao_Paulo` junto de `APP_TIMEZONE=America/Sao_Paulo`. Sem isso, o Laravel pode enviar `Y-m-d H:i:s` no wall-clock local e a sessão PostgreSQL em UTC grava o mesmo valor como se fosse UTC; o painel então converte de UTC para São Paulo e exibe 3h a menos.

## 3. Login local, Microsoft Entra ID e bootstrap

O modo operacional atual separa acesso tecnico e contas Outlook. `admin_users` guarda identidades locais/bootstrap, com `password_hash`, `status`, roles e permissoes tecnicas em banco. `calendar_accounts` representa os usuarios/contas Outlook reais. O SSO continua preparado: o frontend usa MSAL no navegador para obter token interativo do Entra, envia esse token para `POST /api/admin/auth/entra-login`, o backend localiza `calendar_accounts.owner_email`, valida `panel_access_enabled` e cria uma sessao opaca.

O token Entra bruto nao e persistido. A tabela `admin_sessions` guarda apenas `token_hash`, validade, revogacao e metadados operacionais. Para sessoes `entra_calendar_account`, o middleware reidrata a Conta Outlook e o perfil a partir do banco; se `panel_access_enabled`, `panel_access_status` ou o perfil deixarem de permitir acesso, a sessao e bloqueada/revogada.

Variaveis backend:

```env
ADMIN_AUTH_ENABLED=true
ADMIN_DISPLAY_TIMEZONE=America/Sao_Paulo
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
VITE_ADMIN_ENTRA_REDIRECT_URI=http://localhost:5173/admin/login
VITE_ADMIN_ENTRA_SCOPE=api://<admin-api-app-id-or-app-id-uri>/access_as_user
VITE_OPERATIONAL_API_BASE_URL=/api
VITE_SWAGGER_URL=/swagger
```

No App Registration usado como recurso da Admin API, configure **Expose an API** com um scope delegado chamado `access_as_user`. O valor completo pedido pelo frontend deve ser exatamente o App ID URI desse recurso mais `/access_as_user`, por exemplo `api://7180f3f3-8bc4-494c-a2ad-1666027b2fca/access_as_user`. Se o Entra retornar `AADSTS650053`, o resource indicado no scope nao possui esse scope exposto ou o frontend esta apontando para o App Registration errado.

Redirect URIs que devem existir no App Registration SPA do painel:

- desenvolvimento Vite: `http://localhost:5173/admin/login`;
- se usar a rota curta durante desenvolvimento: `http://localhost:5173/login`;
- producao: a URL publica real do painel terminando em `/admin/login`, por exemplo `https://<host>/admin/login`.

Quando usuarios Outlook ja sincronizados tambem devem entrar no painel, habilite o auto-provisionamento Entra com politica explicita:

```env
ADMIN_ENTRA_AUTO_PROVISION_ENABLED=false
ADMIN_ENTRA_AUTO_PROVISION_REQUIRE_CALENDAR_ACCOUNT=true
ADMIN_ENTRA_AUTO_PROVISION_DEFAULT_ROLE=operations_viewer
ADMIN_ENTRA_AUTO_PROVISION_DEFAULT_CALENDAR_PROFILE=own_read_only
ADMIN_ENTRA_AUTO_PROVISION_ALLOWED_DOMAINS=secullum.com.br
ADMIN_ENTRA_AUTO_PROVISION_ALLOWED_GROUP_IDS=
```

O default seguro e desabilitado. Quando habilitado, o login Entra continua em `POST /api/admin/auth/entra-login`: o backend valida o token, procura uma `calendar_account` ativa com `owner_email` igual ao email do token, exige `panel_access_enabled=true`, `panel_access_status=active` e perfil de calendario definido, grava metadados Entra na conta e cria sessao. Nao e criado `admin_user` duplicado para cada Outlook; `admin_users` continuam sendo acesso tecnico local/bootstrap.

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

### Teste de `trusted_application_user`

Acesse `/admin/security/operational-token-test`. Informe o `source_system`, o `credential_id` e o `client_secret` local da integracao. Ao clicar em **Entrar com Microsoft e emitir token**, o painel:

1. abre o login interativo Microsoft pelo MSAL e recebe um `id_token` do usuario;
2. envia o `id_token` para o grant real `POST /api/auth/token`;
3. valida o token opaco emitido em `GET /api/auth/me`;
4. permite copiar o token opaco e abrir o Swagger para testar as rotas operacionais.

O painel nao persiste nem exibe o `id_token`, o token opaco ou o `client_secret`. O segredo e limpo do formulario apos uma emissao bem-sucedida. Essa tela e uma ferramenta de teste; uma integracao de producao deve guardar e usar sua credencial no backend consumidor.

Crie ou rotacione a credencial local usada no teste com:

```powershell
docker compose exec -T app php artisan auth:service-credentials:create calendar_global --json
```

O `client_secret` e exibido somente na criacao. Ele nao e o secret do App Registration Microsoft.

Configuracao backend necessaria:

```env
APP_AUTH_ENTRA_USER_LOGIN_ENABLED=true
APP_AUTH_ENTRA_TENANT_ID=<tenant-id>
APP_AUTH_ENTRA_ALLOWED_AUDIENCES=<application-client-id-do-SPA>
```

Checklist para o TI no App Registration usado pelo SPA do painel:

- o App Registration deve pertencer ao mesmo tenant configurado em `APP_AUTH_ENTRA_TENANT_ID`;
- em **Authentication**, adicionar a plataforma **Single-page application (SPA)** e a redirect URI exata do painel, como `http://localhost:5173/admin/login` ou a URL HTTPS de producao;
- permitir contas conforme a politica do tenant e, se o Enterprise Application exigir atribuicao, atribuir os usuarios que executarao o teste;
- conceder os scopes delegados OIDC `openid`, `profile` e `email`;
- garantir que o token emitido tenha email utilizavel (`email`, `preferred_username` ou `upn`);
- informar o **Application (client) ID** do SPA para incluir em `APP_AUTH_ENTRA_ALLOWED_AUDIENCES`.

O token enviado nesse teste e um `id_token` humano cujo `aud` deve ser o client ID do SPA. Nao use o access token de `client_credentials` para Microsoft Graph, pois ele representa a aplicacao, possui audience do Graph e nao identifica o usuario.

Para a autorizacao local funcionar, o email do usuario autenticado deve corresponder a uma `calendar_accounts.owner_email` ativa, com `sync_enabled=true`, sem exclusao e com `calendar_access_profile_id` definido. A credencial local tambem deve estar ativa e corresponder ao `source_system` informado.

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
- `GET /api/admin/security/calendar-access-profiles`
- `GET /api/admin/security/sessions`, `POST /api/admin/security/sessions/{id}/revoke`
- `POST /api/admin/security/jwt/inspect`
- `POST /api/admin/auth/refresh`

O frontend armazena `expires_at`, renova a sessao antes de expirar e, em `401`, tenta refresh uma vez antes de limpar a sessao. Mudancas em acesso/perfil da Conta Outlook revogam sessoes dessa conta, entao a proxima request deve pedir novo login. Guardrails: nao e permitido desabilitar o ultimo `platform_admin` ativo nem remover sua ultima role `platform_admin`. Senhas e tokens nunca sao retornados pela API.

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
- `admin.roles.manage`
- `admin.calendar_access.manage`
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
- horário do servidor em UTC;
- timezone de exibição usado pelo painel.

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
- ultimo job associado;
- acesso administrativo resolvido para a conta;
- usuarios administrativos que podem ler;
- usuarios administrativos que podem editar;
- origem do acesso: propria conta, equipe, setor ou `platform_admin`.

O painel nao trata `admin_users` como usuarios Outlook. `admin_users` sao identidades tecnicas locais/bootstrap; `calendar_accounts` sao as mailboxes/calendarios Outlook operacionais e tambem a entidade funcional de governanca. A governanca de leitura/escrita e resolvida por `calendar_accounts.calendar_access_profile_id`, com `panel_access_enabled` controlando login humano via Entra.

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
- `GET /api/admin/security/calendar-access-profiles`

Essas rotas exigem `admin.security.read`. Elas retornam usuarios, sessoes e roles locais sem expor tokens, hashes ou segredos.

`POST /api/admin/security/jwt/inspect` tambem exige `admin.security.read` e serve para suporte: identifica token opaco de sessao admin por hash local ou decodifica claims de JWT Entra/Graph sem persistir nem retornar o token bruto. JWTs aparecem como `decoded_unverified`, porque a inspecao e diagnostica; a validacao real de assinatura continua nos middlewares de autenticacao.

Cada `calendar_account` pode receber acesso ao painel e um perfil de acesso a contas/calendarios Outlook:

- `own_read_only`: le somente a propria conta.
- `own_read_write`: le e executa acoes somente na propria conta.
- `own_write_team_sector_read`: le/escreve a propria conta e visualiza equipe/setor.
- `own_write_team_sector_write`: le/escreve a propria conta e equipe/setor.
- `calendar_global_access`: todos os calendarios, com leitura e operacao.

Conta propria e a propria `calendar_accounts.id` autenticada. Escopo de equipe/setor compara os snapshots locais `team_code` e `sector_code` da conta Outlook autenticada com a conta alvo. Se a conta nao tiver perfil, `own`, `team` e `sector` nao concedem acesso. `calendar_global_access` e o perfil global de calendario; `platform_admin` e somente role tecnica local/bootstrap.

O perfil e atribuido pela acao **Editar login e perfil da Conta Outlook** na tela **Contas Outlook**. Essa acao grava em `calendar_accounts.panel_access_enabled`, `panel_access_status` e `calendar_access_profile_id`. O checkbox de login controla apenas se a Conta Outlook pode entrar no painel via Entra ID; o perfil de calendario controla quais contas Outlook a conta autenticada pode visualizar ou operar. A tela **Acesso local/bootstrap** nao cria nem governa usuarios Outlook. Roles tecnicas continuam controlando bootstrap local e nao aparecem no dropdown de perfis de calendario.

Separacao de autorizacao:

- `admin.users.manage`: cria/edita dados basicos do usuario administrativo, status e senha local.
- `admin.roles.manage`: altera roles administrativas do painel.
- `admin.calendar_access.manage`: altera acesso ao painel e perfil de calendario diretamente em Contas Outlook.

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
- No Swagger, para `/api/admin/*`, usar token opaco de sessao admin retornado pelo login administrativo. Para rotas operacionais, a direcao alvo e usar token opaco do microservico retornado por `/api/auth/token`; o token Entra `client_credentials` deve ser tratado apenas como legado enquanto a migracao operacional nao for concluida.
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
- redirect URI configurada no App Registration SPA;
- scope usado por `VITE_ADMIN_ENTRA_SCOPE`;
- se o App Registration de recurso expoe o scope delegado `access_as_user`;
- se existe `calendar_accounts.owner_email` ativo igual ao email do token;
- se `panel_access_enabled=true`, `panel_access_status=active` e ha perfil de calendario na conta.

### Tela vazia

Pode ser ausencia real de dados locais. As telas de leitura nao executam bootstrap, sync ou chamada Graph.

## 10. Limitacoes atuais

- Consumers/grants sao read-only no painel.
- Configuracao Entra e read-only e sanitizada.
- Jobs possuem detalhe dedicado, timeline, payload sanitizado e reprocessamento controlado.
- Acoes de sync por conta e reidratacao de evento dependem do worker; em ambiente local com fila `sync`, a execucao pode ocorrer imediatamente.
- Nao ha CRUD HTTP admin para consumers ou grants.

## 11. Proximos passos

1. CRUD admin de consumers e grants com auditoria.
2. Exportacao de diagnostico sanitizado para suporte.
