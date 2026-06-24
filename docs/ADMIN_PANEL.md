# Painel Administrativo

Documento central do painel administrativo. Consolida funcionalidades, telas, objetivos, seguranca, diagnostico, arquitetura do painel e orientacoes praticas para suporte.


## Visao pratica do painel

## Objetivo

O painel admin oferece uma interface operacional para suporte, seguranca e administracao da plataforma sem depender de consultas manuais ao banco ou ao Microsoft Graph.

## Funcionalidades

- Dashboard operacional.
- Consumers, credenciais, grants, scopes e operations.
- Contas de calendario e perfis de acesso.
- Eventos, detalhe de evento e calendar view.
- Sync status.
- Jobs e reprocessamento.
- Audit logs.
- Integration errors.
- Reconciliation e alertas.
- Security roles e sessoes administrativas.
- Teste administrativo de token operacional para suporte controlado.

## Seguranca No Painel

- Admin API usa sessao administrativa opaca.
- Cada rota exige permissao explicita.
- O teste de token operacional deve estar bloqueado em producao.
- O frontend nao deve armazenar secrets.
- `sessionStorage` pode guardar apenas caminho pos-login.
- Erros de API devem exibir `request_id` quando disponivel para suporte.

## Fluxos Operacionais

### Consumers

Use para cadastrar sistemas externos, origem, credenciais e permissoes. Desativar um consumer bloqueia emissao e uso de sessoes operacionais.

### Eventos

Use para suporte de listagem, detalhe, diagnostico de publicacao, telemetry e reprocessamento relacionado ao evento.

### Jobs

Use para acompanhar estados pendente, processando, concluido, falho e reprocessavel. Jobs Graph usam nomes `graph_event_*`.

### Reconciliation

Use para encontrar divergencias locais entre evento, link de provider, jobs e checkpoints. Acoes automaticas so devem rodar quando marcadas como seguras.

## Troubleshooting Rapido

- Erro de contrato da API: conferir schema Zod, resposta da Admin API e `request_id`.
- Sem permissao: revisar role administrativa.
- Falha de credencial: criar nova credencial e guardar o secret uma unica vez.
- Job falho: abrir detalhe, verificar erro sanitizado e reprocessar se permitido.
- Falha Graph: revisar credentials, permissoes Microsoft Graph, tenant e rate limit.


## Guia completo do painel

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

Por padrao, a sessao admin e transportada somente por cookie `HttpOnly` definido pela Admin API. `Authorization: Bearer` para rotas `/api/admin/*` deve permanecer desabilitado (`ADMIN_ALLOW_AUTHORIZATION_HEADER=false`) fora de testes de compatibilidade controlados.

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
ADMIN_ALLOW_AUTHORIZATION_HEADER=false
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

No App Registration usado como recurso da Admin API, configure **Expose an API** com um scope deanterior chamado `access_as_user`. O valor completo pedido pelo frontend deve ser exatamente o App ID URI desse recurso mais `/access_as_user`, por exemplo `api://7180f3f3-8bc4-494c-a2ad-1666027b2fca/access_as_user`. Se o Entra retornar `AADSTS650053`, o resource indicado no scope nao possui esse scope exposto ou o frontend esta apontando para o App Registration errado.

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

Por seguranca, o backend tambem protege essa rota com `admin.tokens.manage`, rate limit proprio e a flag `ADMIN_OPERATIONAL_TOKEN_TEST_ENABLED`. Em `APP_ENV=production`, a flag deve permanecer desligada salvo durante uma janela operacional controlada.

Crie ou rotacione a credencial local usada no teste com:

```powershell
docker compose exec -T app php artisan auth:service-credentials:create external_partner --json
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
- conceder os scopes deanteriors OIDC `openid`, `profile` e `email`;
- garantir que o token emitido tenha email utilizavel (`email`, `preferred_username` ou `upn`);
- informar o **Application (client) ID** do SPA para incluir em `APP_AUTH_ENTRA_ALLOWED_AUDIENCES`.

O token enviado nesse teste e um `id_token` humano cujo `aud` deve ser o client ID do SPA. Nao use o access token de `client_credentials` para Microsoft Graph, pois ele representa a aplicacao, possui audience do Graph e nao identifica o usuario.

Para a autorizacao local funcionar, o email do usuario autenticado deve corresponder a uma `calendar_accounts.owner_email` ativa, com `sync_enabled=true`, sem exclusao e com `calendar_access_profile_id` definido. A credencial local tambem deve estar ativa e corresponder ao `source_system` informado para auditoria/autorizacao da requisicao; esse valor nao separa contas Outlook por origem.

Primeira carga:

```powershell
docker compose exec -T app php artisan migrate --force
docker compose exec -T app php artisan admin:sync-roles
docker compose exec -T app php artisan admin:bootstrap-user --email=admin@empresa.com --name="Admin Empresa" --password="<senha-forte>" --role=platform_admin --active=1
docker compose exec -T app php artisan admin:list-users
```

Rotas administrativas de seguranca expostas no painel:

- `GET /api/admin/security/roles`, `GET /api/admin/security/roles/{id}`
- `PATCH /api/admin/security/roles/{id}/permissions`
- `GET /api/admin/security/calendar-access-profiles`
- `GET /api/admin/security/sessions`, `POST /api/admin/security/sessions/{id}/revoke`
- `POST /api/admin/security/jwt/inspect`
- `POST /api/admin/auth/refresh`

O frontend armazena `expires_at`, renova a sessao antes de expirar e, em `401`, tenta refresh uma vez antes de limpar a sessao. Mudancas em acesso/perfil da Conta Outlook revogam sessoes dessa conta, entao a proxima request deve pedir novo login. O acesso local/bootstrap fica restrito a primeira carga e emergencia via configuracao/comandos operacionais, nao como tela do painel. Senhas e tokens nunca sao retornados pela API.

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

### Mapa das telas

Todas as telas protegidas usam sessao administrativa, permissao explicita e
dados locais da Admin API. O painel nao consulta Microsoft Graph diretamente em
telas de leitura. As consultas do frontend atualizam automaticamente a cada 30s
somente enquanto a tela estiver aberta/montada; abas em background nao fazem
polling.

| Tela | Rota frontend | Permissao de menu | Finalidade |
| --- | --- | --- | --- |
| Login | `/admin/login` | publica | Autenticar via bootstrap/local ou Entra e emitir sessao administrativa opaca. |
| Troca de senha | `/admin/change-password` | sessao autenticada | Trocar senha quando `must_change_password=true`; demais rotas ficam bloqueadas ate concluir. |
| Visao geral | `/admin/dashboard` | `admin.dashboard.read` | Resumo operacional executivo com indicadores de eventos, jobs, sync, reconciliacao e atencoes atuais. |
| Eventos | `/admin/events` | `admin.events.read` | Buscar eventos canonicos locais, publication state, operation state, organizacao e registros excluidos. |
| Detalhe do evento | `/admin/events/{eventId}` | `admin.events.read` | Investigar um evento, publication diagnostics, telemetry, jobs, erros, auditoria e reconciliacao do evento. |
| Contas Outlook | `/admin/graph/accounts` | `admin.graph.read` | Gerenciar contas Outlook locais, sync, acesso ao painel, perfil de calendario e snapshots organizacionais. |
| Organizacao | `/admin/organization` | `admin.sync.read` | Ver equipes e setores derivados dos snapshots locais das contas. |
| Sincronizacao | `/admin/sync-status` | `admin.sync.read` | Acompanhar estado atual de sync por conta, checkpoints, ultimo job por conta e atencoes filtradas. |
| Jobs | `/admin/jobs` | `admin.jobs.read` | Listar trabalhos operacionais, indicadores sobre todos os registros filtrados, reprocessar falhas e marcar falhas como vistas. |
| Detalhe do job | `/admin/jobs/{syncJobId}` | `admin.jobs.read` | Ver payload sanitizado, timeline, evento/conta relacionados, erros de integracao e auditoria do job. |
| Reconciliação | `/admin/reconciliation` | `admin.reconciliation.read` | Listar achados atuais de consistencia entre evento local, links Graph, jobs, checkpoints e diagnostics. |
| Detalhe da reconciliação | `/admin/reconciliation/{findingId}` | `admin.reconciliation.read` | Ver evidencia do achado, evento/conta/job relacionados e executar ou ignorar acao segura. |
| Erros | `/admin/integration-errors` | `admin.audit.read` | Consultar historico de falhas de integracao, resolver/marcar como visto e correlacionar com entidade relacionada. |
| Saude | `/admin/health` | `admin.health.read` | Ver readiness local de API, banco, fila, cache e configuracao sem chamar Graph real. |
| Auditoria | `/admin/audit-logs` | `admin.audit.read` | Consultar trilha operacional e de seguranca, request/correlation ids, entidade, status, erro e duracao. |
| Consumers | `/admin/consumers` | `admin.consumers.manage` | Cadastrar e manter consumers operacionais, scopes, operations, grants e credenciais locais. |
| Entra | `/admin/entra` | `admin.health.read` | Ver configuracao sanitizada de tenant, audience, JWKS, Graph client e regras organizacionais. |
| Perfis de calendario | `/admin/security/roles` | `admin.security.read` | Consultar roles tecnicas e gerenciar perfis funcionais de acesso a calendarios. |
| Sessoes | `/admin/security/sessions` | `admin.security.read` | Consultar sessoes administrativas e revogar sessoes quando permitido. |
| Validar token | `/admin/security/jwt` | `admin.security.read` | Inspecionar token opaco admin por hash local ou decodificar JWT sem validar assinatura e sem persistir token bruto. |
| Teste auth usuario | `/admin/security/operational-token-test` | `admin.tokens.manage` | Testar o grant operacional `trusted_application_user` contra `/api/auth/token` e `/api/auth/me`. |

### Erros, Jobs e Reconciliação

As tres telas se complementam:

- **Erros** e historico de falhas tecnicas de integracao. Um erro pode estar
  resolvido ou ser apenas evidencia passada.
- **Jobs** e a trilha operacional de trabalho assincrono. O job continua no
  historico mesmo apos sucesso posterior, reprocessamento ou visto manual.
- **Reconciliação** e estado atual de consistencia. Um achado deve ficar aberto
  somente enquanto o problema ainda for atual; quando um job posterior corrige o
  estado ou um delete Graph conclui, o achado deve ser resolvido.

Use **Erros** para saber qual chamada falhou, **Jobs** para saber qual trabalho
foi executado/reprocessado, e **Reconciliação** para saber o que ainda exige
acao operacional no estado atual.

### Dashboard operacional

Rota frontend: `/admin/dashboard`

API: `GET /api/admin/dashboard`

Mostra:

- status geral;
- total de eventos monitorados;
- jobs pendentes;
- jobs com falha atual;
- contas Outlook/Graph;
- indicadores de reconciliacao;
- ultima sincronizacao conhecida.

O indicador de jobs com falha deve representar erro atual: para sync de conta,
so entra quando o ultimo job relevante da conta ainda falhou e a conta esta com
sync ativo. Falhas historicas que foram superadas por sucesso posterior ou por
sync desativado nao devem manter atencao aberta.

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

Ordenacao server-side:

- `title`;
- `owner_email`;
- `starts_at`;
- `source_system`;
- `status`;
- `publication_state`;
- `team_name`.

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

APIs:

- `GET /api/admin/sync-status`: resumo operacional leve, ultimo job global e
  amostra de jobs reprocessaveis.
- `GET /api/admin/sync-status/accounts`: tabela paginada de contas, resumo e
  opcoes de filtro da tela.

Mostra localmente:

- jobs pendentes;
- status por conta paginado;
- ultimo job por conta;
- checkpoint por conta;
- contas sem atencao;
- contas com falha atual;
- jobs reprocessaveis.

Essa tela lista contas, nao jobs avulsos. Os indicadores da tabela sao
calculados pela Admin API sobre todos os registros que batem com os filtros
atuais, nao apenas sobre a pagina visivel. Por padrao, a listagem mostra contas
com sync ativo; o filtro de Sync permite incluir contas inativas para auditoria.
Contas com `sync_enabled=false` nao devem manter falha atual no indicador de
atencao, ainda que exista erro historico.

### Calendar Accounts / Graph Accounts

Rota frontend: `/admin/graph/accounts`

APIs:

- `GET /api/admin/calendar-accounts`
- `POST /api/admin/calendar-accounts`
- `PATCH /api/admin/calendar-accounts/{id}`

Mostra:

- owner email;
- source system;
- perfil de calendario e login no painel;
- status operacional de sync;
- ultimo sync;
- team/sector snapshot;
- status de resolucao organizacional;

O painel nao trata `admin_users` como usuarios Outlook. `admin_users` sao identidades tecnicas locais/bootstrap; `calendar_accounts` sao as mailboxes/calendarios Outlook operacionais e tambem a entidade funcional de governanca. A governanca de leitura/escrita e resolvida por `calendar_accounts.calendar_access_profile_id`, com `panel_access_enabled` controlando login humano via Entra.

O cadastro da Conta Outlook pode ser criado pelo painel em `POST /api/admin/calendar-accounts`; essa rota cria a conta local geral da plataforma, associa o perfil de calendario e solicita um sync completo inicial. O painel nao diferencia External Partner e HR System no cadastro da conta. O cadastro existente e atualizado por `PATCH /api/admin/calendar-accounts/{id}`. Essa rota ajusta `sync_enabled`, `panel_access_enabled`, `panel_access_status`, `calendar_access_profile` e `panel_access_notes` sem executar sync. As rotas `sync-full`, `sync-incremental`, `sync-range` e `recover` ficam restritas a criar jobs operacionais. A listagem normal mostra contas com `sync_enabled=true`; use o filtro de status para ver contas inativas.

### Jobs e reprocessamento

Rota frontend: `/admin/jobs`

APIs:

- `GET /api/admin/jobs`
- `GET /api/admin/jobs/{syncJobId}`
- `POST /api/admin/jobs/{syncJobId}/acknowledge`
- `POST /api/admin/jobs/{syncJobId}/reprocess`

Jobs com `status=failed` exibem acao de reprocessamento. A acao agenda novo job via pipeline existente e registra auditoria pelo servico de sync. Jobs `completed` ou `processing` nao sao reprocessados automaticamente para evitar duplicidade operacional.

A listagem de jobs retorna resumo operacional e indicadores calculados sobre
todos os registros que correspondem aos filtros atuais, nao somente sobre a
pagina visivel. Jobs falhos podem ser marcados como **Visto**; isso preserva a
trilha historica em `sync_jobs`, mas remove o job de `summary.failed` e
`summary.reprocessable`. Quando `status=failed`, a tela permite filtrar por
falhas vistas ou nao vistas.

A listagem nao expõe `payload`; use o detalhe do job para diagnostico completo.
O backend pode carregar dados internos necessarios para calcular campos
derivados, mas responses devem continuar sanitizadas.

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

A reconciliacao e individual por evento. Jobs de sync incremental atualizam o
read model local da conta, mas os achados sao criados ao analisar cada evento e
cruzar evento local, `event_links`, jobs Graph associados ao `event_id`,
checkpoints e diagnostics. O campo **ultimo job** usa tempo operacional do job
(`finished_at`, `started_at`, `created_at`) e nao `updated_at`, para que acoes
administrativas como marcar visto nao facam um job antigo parecer o mais
recente.

O codigo `failed_operation` representa falha atual de operacao Graph ligada ao
evento. Falhas historicas nao devem permanecer abertas quando uma operacao
posterior concluiu com sucesso ou quando o evento foi deletado, o link Graph
esta `deleted` e o delete Graph concluiu.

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

Acoes proibidas No modelo atual:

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

API:

- `GET /api/admin/integration-errors`
- `POST /api/admin/integration-errors/{id}/resolve`

Mostra erros locais de integracao e mensagens sanitizadas, com resumo operacional,
detalhes do registro e filtros por situacao, retentativa, origem, provider,
operacao, entidade e codigo. O filtro `status` aceita `open` para erros sem
`resolved_at` e `resolved` para erros resolvidos.

Na listagem, erros ligados a `calendar_account` exibem a conta Outlook
relacionada por `related_account.owner_email`/`display_name`; o UUID tecnico da
entidade fica no modal de detalhes. A acao de resolver marca o erro como visto
preenchendo `resolved_at` e registra auditoria em `audit_logs` com
`operation_type=admin_integration_error_mark_seen`.

A listagem nao inclui `payload`; contexto tecnico completo deve ficar em
detalhes/telemetria correlacionada. Tokens, secrets e headers sensiveis nao
devem aparecer.

### Audit Logs

Rota frontend: `/admin/audit-logs`

APIs:

- `GET /api/admin/audit-logs`
- `GET /api/admin/audit-logs/{auditLogId}`

A listagem mostra resumo operacional paginado sem `metadata` completo:

- request_id;
- correlation_id;
- source_system;
- operation_type;
- entity_type/entity_id;
- provider;
- status;
- duracao;
- erro;

O modal de detalhes busca o registro individual por `GET /api/admin/audit-logs/{auditLogId}` e carrega `metadata`
sanitizado sob demanda. Isso evita transportar JSON tecnico completo em cada linha da listagem.

`duration_ms` pode aparecer vazio quando o ponto que gravou a auditoria nao mediu
duracao da operacao. A tela identifica esses registros como `Nao medido` e
permite filtrar por duracao medida ou nao medida.

### Consumers e grants

Rota frontend: `/admin/consumers`

APIs:

- `GET /api/admin/consumers`
- `POST /api/admin/consumers`
- `PATCH /api/admin/consumers/{id}`
- `GET /api/admin/consumers/{id}/credentials`
- `POST /api/admin/consumers/{id}/credentials`
- `POST /api/admin/consumers/{id}/credentials/{credentialId}/revoke`

Mostra e permite editar os consumers persistidos:

- consumer_id;
- entra_app_id;
- source_system;
- enabled;
- allow_all_accounts;
- scopes;
- operations;
- grants.

A listagem permite filtrar consumers por status, origem e alcance
(`all_accounts` ou limitado por grants). A edicao preserva `consumer_id` e
organiza cadastro, estado, scopes, operations e grants em secoes separadas.

O `consumer_id` nao e editavel pelo painel para preservar credenciais, sessoes e auditoria existentes. O bootstrap inicial ainda pode ser feito por `php artisan consumers:sync-from-config --apply`.

Credenciais locais podem ser criadas e revogadas pelo painel. O
`client_secret` e exibido somente na criacao; depois disso a API retorna apenas
metadados e nunca retorna `secret_hash` ou segredo bruto.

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

Rotas frontend:

- `/admin/security/roles`
- `/admin/security/sessions`
- `/admin/security/jwt`
- `/admin/security/operational-token-test`

APIs:

- `GET /api/admin/security/sessions`
- `POST /api/admin/security/sessions/{id}/revoke`
- `GET /api/admin/security/roles`
- `GET /api/admin/security/calendar-access-profiles`
- `POST /api/admin/security/calendar-access-profiles`
- `PATCH /api/admin/security/calendar-access-profiles/{id}`
- `POST /api/admin/security/jwt/inspect`
- `POST /api/auth/token`
- `GET /api/auth/me`

As rotas de leitura exigem `admin.security.read`. Criacao, edicao e ativacao/desativacao de perfil exigem `admin.calendar_access.manage`. Elas retornam sessoes, roles tecnicas e perfis funcionais sem expor tokens, hashes ou segredos.

`POST /api/admin/security/jwt/inspect` tambem exige `admin.security.read` e serve para suporte: identifica token opaco de sessao admin por hash local ou decodifica claims de JWT Entra/Graph sem persistir nem retornar o token bruto. JWTs aparecem como `decoded_unverified`, porque a inspecao e diagnostica; a validacao real de assinatura continua nos middlewares de autenticacao.

Cada `calendar_account` pode receber acesso ao painel e um perfil de acesso a contas/calendarios Outlook:

- `own_read_only`: le somente a propria conta.
- `own_read_write`: le e executa acoes somente na propria conta.
- `own_write_team_sector_read`: le/escreve a propria conta e visualiza equipe/setor.
- `own_write_team_sector_write`: le/escreve a propria conta e equipe/setor.
- `own_write_team_read`: propria escrita + equipe leitura.
- `global_read_write`: le/escreve todas as Contas Outlook, sem depender de equipe/setor.

Conta propria e a propria `calendar_accounts.id` autenticada. Escopo de equipe/setor compara os snapshots locais `team_code` e `sector_code` da conta Outlook autenticada com a conta alvo. Se a conta nao tiver perfil, `own`, `team` e `sector` nao concedem acesso. `own_write_team_read` concede leitura de equipe sem ampliar escrita para fora da propria conta. `global_read_write` e um perfil funcional de Conta Outlook para operacao global de calendario; `platform_admin` continua sendo somente role tecnica local/bootstrap.

Perfis de calendario sao gerenciados na tela **Perfis de calendario**, com busca, ordenacao, paginacao, criacao, edicao e ativacao/desativacao. Um perfil so pode ser desativado quando `accounts_count=0`; perfis desativados nao aparecem no dropdown de atribuicao e nao concedem permissoes.

O perfil e atribuido pela acao **Editar cadastro** na tela **Contas Outlook**. Essa acao grava em `calendar_accounts.sync_enabled`, `panel_access_enabled`, `panel_access_status`, `calendar_access_profile_id` e `panel_access_notes`. O checkbox de login controla apenas se a Conta Outlook pode entrar no painel via Entra ID; o perfil de calendario controla quais contas Outlook a conta autenticada pode visualizar ou operar. Nao existe tela de Acesso local no painel; bootstrap local permanece apenas para emergencia operacional. Roles tecnicas continuam controlando bootstrap local e nao aparecem no dropdown de perfis de calendario.

Separacao de autorizacao:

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
- No Swagger, para `/api/admin/*`, usar token opaco de sessao admin retornado pelo login administrativo. Para rotas operacionais, a direcao alvo e usar token opaco do microservico retornado por `/api/auth/token`; o token Entra `client_credentials` deve ser tratado apenas como anterior somente quando explicitamente documentado para o ambiente.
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
- se o App Registration de recurso expoe o scope deanterior `access_as_user`;
- se existe `calendar_accounts.owner_email` ativo igual ao email do token;
- se `panel_access_enabled=true`, `panel_access_status=active` e ha perfil de calendario na conta.

### Tela vazia

Pode ser ausencia real de dados locais. As telas de leitura nao executam bootstrap, sync ou chamada Graph.

## 10. Limitacoes atuais

- Configuracao Entra e read-only e sanitizada.
- Jobs possuem listagem leve e detalhe dedicado com timeline, payload sanitizado e reprocessamento controlado.
- Acoes de sync por conta e reidratacao de evento dependem do worker; em ambiente local com fila `sync`, a execucao pode ocorrer imediatamente.
- Credenciais de consumers exibem o segredo bruto somente no momento da criacao; depois disso o painel mostra apenas metadados.
- Acoes de reconciliacao continuam restritas a reparos seguros; recriacao cega de evento Graph e sobrescrita local permanecem bloqueadas.

## 11. Proximos passos

1. Exportacao de diagnostico sanitizado para suporte.
2. Relatorios operacionais consolidados por conta/equipe/setor.


## Arquitetura e diagnostico do painel

## Objetivo

Este documento registra o estado atual do painel administrativo, os riscos
tecnicos identificados e a arquitetura alvo para sua evolucao. O painel deve
continuar separado da autenticacao operacional usada por HR System e Calendar
Global.

## Estado atual

O painel e uma SPA React em `frontend/admin`, servida separadamente da Admin API
Laravel em `/api/admin/*`.

- O frontend possui 24 arquivos de pagina e 20 rotas protegidas.
- O backend possui 51 rotas administrativas: 3 publicas de autenticacao, 48
  protegidas por sessao e 45 protegidas tambem por permissao.
- As respostas consumidas pelo frontend sao validadas com Zod.
- O backend aplica autorizacao definitiva por `admin.auth` e
  `admin.permission`.
- Tokens administrativos sao opacos; o banco persiste somente o hash.
- Payloads operacionais exibidos pelo painel passam por sanitizacao no backend.

## Validacao executada

Validacoes automatizadas executadas em 6 de junho de 2026:

- `62` testes administrativos passaram, com `347` assertions.
- Lint do frontend concluiu sem erros e com 3 warnings.
- Build de producao concluiu, gerando um bundle JavaScript unico de
  `679.59 kB` (`185.90 kB` gzip).
- As rotas publicas de health responderam `200`.
- Rotas administrativas protegidas responderam `401` sem token.
- Nao existem testes automatizados de frontend, componentes, navegacao ou
  responsividade.

Validacoes automatizadas executadas em 7 de junho de 2026 apos hardening:

- `84` testes direcionados do painel passaram, com `428` assertions.
- A suite completa Docker passou com `431` testes e `2612` assertions.
- Lint do frontend concluiu sem warnings.
- Build de producao concluiu com rotas lazy e chunks separados.
- Bundle JavaScript inicial caiu de `679.59 kB` para cerca de `320 kB`.
- Route list confirmou `51` rotas administrativas.
- `npm run test` do frontend passou com cobertura inicial de permissoes, menu
  administrativo e storage de sessao.
- `npm run build:ci` passou validando budget de bundle.
- A listagem admin de eventos passou a ter budget automatizado de queries para
  resultado paginado.
- A SPA admin passou a declarar Content Security Policy no `index.html`.

Validacoes automatizadas adicionais em 7 de junho de 2026 apos migracao de
sessao administrativa para cookie:

- `68` testes direcionados de Admin API passaram, com `389` assertions.
- `npm run test`, `npm run lint` e `npm run build` passaram no frontend.
- O login administrativo passou a ter teste cobrindo resposta sem `data.token`,
  cookie de sessao `HttpOnly` e autenticacao subsequente somente via cookie.
- O logout administrativo passou a limpar o cookie e revogar a sessao
  persistida.

A inspecao visual autenticada de todas as telas deve ser repetida em navegador
desktop e mobile. Nesta validacao, a ferramenta de navegador autenticado nao
estava disponivel; portanto, a analise visual foi baseada na estrutura React,
classes responsivas, componentes compartilhados e build.

O projeto ainda nao possui Playwright ou runner E2E instalado no
`frontend/admin`; por isso, smoke visual autenticado permanece como validacao
manual/CI futura.

O servidor Vite local estava ouvindo na porta `5173`, mas retornou resposta
vazia no smoke HTTP. Isso impede afirmar que as rotas frontend estavam
funcionando em runtime nesta rodada.

### Cobertura de rotas

As chamadas usadas pelo frontend possuem rotas correspondentes no backend. Os
testes atuais cobrem autenticacao, permissao, eventos, jobs, contas, sync,
reconciliacao, auditoria, organizacao, Entra e seguranca.

Todas as rotas chamadas diretamente pelo frontend possuem rota backend
correspondente. Os endpoints de detalhe de usuario, role e finding de
reconciliacao passaram a ter happy path coberto na API, mesmo quando parte deles
nao e usada diretamente pela interface atual.

### Validacao por tela

| Tela | Situacao atual | Principal risco ou proxima validacao |
| --- | --- | --- |
| Login e troca de senha | Fluxos backend cobertos; layout compacto | Validar visualmente erros longos, redirect Entra e mobile |
| Dashboard | Contrato e permissao cobertos | Medir queries e tempo com massa real |
| Health | Contrato coberto; nao chama Graph live | Confirmar se o indicador de fila representa saude real |
| Eventos | Listagem, filtros e budget de queries cobertos | Medir latencia com massa real e revisar indices se necessario |
| Detalhe de evento | Detalhe, telemetry e acoes cobertos | Pagina grande; validar payloads longos e mobile |
| Sync status | Endpoint coberto | Herda custo elevado da listagem de contas |
| Contas Outlook | Leitura, perfis, acoes e modais responsivos cobertos por build | Validar visualmente com dados longos e massa real |
| Jobs | Listagem, detalhe e reprocessamento cobertos | Validar payloads extensos e volume alto |
| Reconciliacao | Resumo, alertas, acoes e listagem com latest job em lote cobertos | Validar tempo com volume alto de findings |
| Detalhe de reconciliacao | Happy path direto coberto e retorna latest job | Validar payload longo e mobile |
| Erros de integracao | Contrato e sanitizacao cobertos | Validar busca e payloads grandes em producao |
| Auditoria | Contrato e sanitizacao cobertos | Planejar retencao e indices para crescimento |
| Consumers | Rota, tela e teste direto existem | Tela continua read-only por decisao funcional atual |
| Organizacao | Happy path coberto | Evitar carregar ate 1000 contas em memoria |
| Configuracao Entra | Happy path sanitizado coberto | Manter somente leitura e sem secrets |
| Usuarios | CRUD, detalhe, status e senha cobertos | Validar visualmente formularios longos e estados de erro |
| Roles | Lista, detalhe e update backend cobertos; login nao sobrescreve permissoes | Tela ainda nao permite editar permissoes |
| Sessoes | Lista, refresh, revogacao e reducao de escrita cobertos | Medir concorrencia em ambiente com uso real |
| Inspecao de token | Tokens opacos e JWT cobertos sem exposicao | Manter ferramenta restrita e auditada |
| Teste de token operacional | Fluxo implementado e nao persiste secret | Requer smoke humano Entra em ambiente real |

## Diagnostico por risco

### Risco critico: permissoes de roles podem ser sobrescritas

`AdminAuthTokenService::issueSession()` executa `syncDefaultRoles()` ao emitir
ou renovar uma sessao. Esse metodo remove e recria as permissoes das roles
padrao.

Ao mesmo tempo, a Admin API permite alterar permissoes de roles. Assim, uma
alteracao feita pela API pode ser revertida silenciosamente no proximo login ou
refresh.

Direcao:

- executar sincronizacao de catalogo somente em migration, deploy ou comando
  administrativo explicito;
- definir se roles padrao sao imutaveis ou customizaveis;
- adicionar teste que altera uma role, emite nova sessao e confirma a politica
  escolhida.

Status em 7 de junho de 2026: corrigido. Login, refresh e listagem de roles nao
ressincronizam permissoes de forma destrutiva. O comando `admin:sync-roles`
continua sendo a acao explicita para restaurar o catalogo padrao.

### Risco alto: consultas N+1 e crescimento nao linear

As listagens administrativas executam consultas adicionais para cada item:

- contas: governance, checkpoint e ultimo job por conta;
- eventos: link, jobs e ultimo erro por evento;
- reconciliacao: ultimo job por finding.

`accountGovernance()` ainda carrega todas as contas habilitadas para cada conta
listada, criando comportamento proximo de O(n x m). Com dados reais, as telas
de contas, eventos, sync status e reconciliacao tendem a degradar rapidamente.

Direcao:

- criar read models ou queries agregadas especificas para cada tela;
- carregar relacionamentos e ultimos registros em lote;
- separar resumo de governance da listagem e carregar detalhe sob demanda;
- adicionar limites de query e testes de desempenho com massa representativa.

Status em 7 de junho de 2026: parcialmente corrigido. A listagem de Contas
Outlook carrega ultimos jobs/checkpoints em lote e reutiliza contas operadoras
no calculo de governance. A reconciliacao carrega `latest_job` em lote para a
pagina atual, e o detalhe de finding tambem reaproveita a busca em lote para o
evento consultado. A listagem de eventos passou a paginar no banco antes de
mapear os eventos canonicos e aplica filtros de publication/operation por
subqueries SQL. Tambem ha budget automatizado de queries para a listagem
paginada. Ainda falta medir latencia com massa real e definir budget formal de
tempo de resposta.

### Risco alto: endpoints de autenticacao admin sem rate limit HTTP

`/api/admin/auth/login`, `/api/admin/auth/entra-login` e
`/api/admin/auth/refresh` nao usam middleware de rate limit. O login local
possui lockout por usuario conhecido, mas isso nao protege integralmente o
endpoint, o bootstrap, o login Entra ou o refresh contra abuso distribuido.

Direcao:

- aplicar rate limit separado para login, Entra e refresh;
- usar chave composta por IP, identidade normalizada e tipo de fluxo;
- auditar bloqueios sem registrar tokens ou senhas.

Status em 7 de junho de 2026: corrigido para login local, login Entra e refresh
administrativos, com headers `Retry-After` e auditoria sanitizada.

### Risco alto: sessao exposta ao JavaScript

O token opaco administrativo completo era persistido em `localStorage`. Essa
escolha simplificava a SPA, mas aumentava o impacto de qualquer XSS. A
arquitetura segura definida para producao e sessao por cookie `HttpOnly`.

Direcao:

- preferir cookie `HttpOnly`, `Secure` e `SameSite` para a sessao do painel;
- se a migracao nao for imediata, aplicar CSP restritiva, revisar dependencias
  e reduzir o TTL do token persistido;
- manter token Entra, secrets e payloads sensiveis fora de storage e logs.

Status em 7 de junho de 2026: corrigido para o fluxo principal. A Admin API
define cookie de sessao `HttpOnly`, `SameSite=Lax`, path `/api/admin` e
`Secure` por padrao em producao. Por padrao, `data.token` nao e retornado nas
respostas de login, refresh e login Entra (`ADMIN_EXPOSE_TOKEN_IN_RESPONSE=false`).
O frontend envia credenciais com `withCredentials`, aceita sessoes sem token no
JSON e usa o cookie para refresh/logout. A exposicao do token no corpo da
resposta fica como compatibilidade controlada para testes ou ferramentas
manuais, quando explicitamente habilitada. A Admin API tambem retorna
`no-store`, `X-Frame-Options`, `X-Content-Type-Options`,
`Content-Security-Policy`, `Referrer-Policy` e `Permissions-Policy`; o
`index.html` do frontend declara Content Security Policy restritiva. Ainda falta validar os atributos reais do cookie atras do
proxy HTTPS de homologacao/producao.

### Navegacao respeita permissoes do usuario

O menu renderiza somente modulos permitidos para a sessao autenticada e as rotas
do frontend tambem aplicam `ProtectedRoute` com permissao explicita. O backend
bloqueia acessos sem permissao mesmo quando a URL e chamada manualmente.

Direcao:

- associar cada rota e item de menu a uma permissao;
- ocultar modulos inacessiveis e desabilitar apenas acoes contextuais;
- manter a validacao definitiva no backend.

Status em 7 de junho de 2026: corrigido no frontend. Menu e rotas renderizadas
passaram a exigir permissao minima no cliente, mantendo o backend como barreira
definitiva.

### Risco medio: bundle inicial ainda grande

As paginas roteaveis usam `React.lazy`, mas o chunk principal ainda fica acima
do limite recomendado pelo Vite por concentrar providers, schemas, cliente HTTP
e dependencias compartilhadas.

Direcao:

- separar MSAL, schemas e ferramentas de diagnostico em chunks;
- definir budget de bundle no CI.

Status em 7 de junho de 2026: corrigido. Rotas foram convertidas para lazy
loading e o bundle inicial caiu para aproximadamente `320 kB` no build validado.
O projeto passou a ter verificacao de budget para o bundle inicial e chunk MSAL
em CI.

### Risco medio: escrita de sessao em toda request

`actorFromToken()` atualiza `admin_sessions.last_seen_at` em toda request
autenticada. Em uso intenso, leituras do painel geram escrita constante no
banco e aumentam contencao e volume de WAL.

Direcao:

- atualizar `last_seen_at` somente apos uma janela minima;
- considerar cache ou atualizacao assincrona;
- medir antes e depois com concorrencia representativa.

Status em 7 de junho de 2026: corrigido parcialmente. `last_seen_at` passou a
ser gravado somente fora da janela configuravel
`ADMIN_SESSION_LAST_SEEN_WRITE_INTERVAL_SECONDS`.

### Risco medio: refresh pode deixar estado React desatualizado

O interceptor Axios renova a sessao e atualiza o armazenamento local de estado
na SPA, mas nao deve depender de token exposto ao JavaScript. Ate a
centralizacao do session manager, expiracao, usuario e permissoes podiam ficar
divergentes.

Direcao:

- centralizar renovacao em um unico session manager;
- publicar mudancas de sessao para o provider;
- testar concorrencia de requests `401`, rotacao de token e mudanca de
  permissao.

Status em 7 de junho de 2026: corrigido. O storage administrativo emite evento
de mudanca de sessao, o `AuthProvider` reidrata o estado quando a sessao muda, e
o refresh passou a ser centralizado em `adminSessionManager`, compartilhado pelo
provider e pelo interceptor Axios. O frontend tambem possui teste automatizado
garantindo que refreshes concorrentes reutilizam a mesma promessa, inclusive em
sessao cookie-only sem token no JSON.

### Risco medio: ausencia de testes frontend e regressao visual

Nao existem testes de componentes, rotas, estados de erro, permissoes ou
responsividade. Os testes de backend garantem contratos e autorizacao, mas nao
detectam menu quebrado, modal fora da viewport ou texto longo sobreposto.

Direcao:

- adicionar testes unitarios para auth, permissoes, schemas e formatadores;
- adicionar testes de integracao para paginas criticas;
- adicionar smoke E2E desktop/mobile para login, dashboard, eventos, contas,
  jobs, reconciliacao e seguranca.

Status em 7 de junho de 2026: parcialmente corrigido. O frontend passou a ter
`npm run test` com cobertura inicial para permissoes, filtro de menu por perfil
e eventos de mudanca da sessao administrativa. Isso cobre parte de auth e
navegacao, mas ainda nao cobre componentes renderizados, paginas criticas,
smoke E2E autenticado nem regressao visual.

### Risco baixo: ergonomia e organizacao visual

- O menu mobile contem muitos itens em uma faixa horizontal rolavel.
- Modais de contas nao possuem limite de altura e scroll interno explicito.
- Email no header nao possui truncamento para valores longos.
- `CalendarAccountsPage`, `EventDetailsPage` e `ReconciliationPage` concentram
  muitas responsabilidades.
- A tela de roles e somente leitura, apesar de existir endpoint cliente para
  atualizar permissoes.

Direcao:

- adotar drawer/menu agrupado no mobile;
- padronizar modal responsivo e tratamento de texto longo;
- dividir paginas grandes por feature e operacao;
- alinhar funcionalidades visiveis com os endpoints realmente suportados.

Status em 7 de junho de 2026: parcialmente corrigido. O menu mobile foi
substituido por drawer vertical com overlay, e os modais de Contas Outlook
passaram a ter altura maxima, scroll interno e fechamento consistente. Regras
puras de acesso/governance de `CalendarAccountsPage` foram extraidas para
`features/calendarAccounts/accountAccess.ts` e cobertas pelo runner leve do
frontend. Ainda faltam divisoes equivalentes para detalhe de evento e
reconciliacao.

## Arquitetura alvo

### Frontend

- `routes`: declaracao lazy e metadados de permissao por rota.
- `features`: modulos isolados de dashboard, eventos, contas, jobs,
  reconciliacao e seguranca.
- `api`: cliente gerado ou validado a partir do OpenAPI, com schemas Zod nas
  fronteiras.
- `auth`: session manager unico baseado em cookie HttpOnly por padrao.
- `shared`: tabelas, modais, filtros, estados e layout responsivos testados.

### Backend

- autenticacao admin com rate limit, rotacao atomica e auditoria sanitizada;
- sincronizacao de roles fora do caminho de login;
- queries/read models projetados por tela, sem consultas por item;
- endpoints de detalhe para dados caros que nao pertencem a listagens;
- metricas de latencia, quantidade de queries, erros e bloqueios de auth.

### Qualidade

- contratos e permissoes testados no backend;
- componentes e auth testados no frontend;
- smoke E2E em desktop e mobile;
- budgets de bundle, latencia e quantidade maxima de queries no CI.

## Ordem de execucao

### Fase 1: corrigir seguranca e consistencia

Status: concluida para o escopo desta rodada.

1. Remover `syncDefaultRoles()` do caminho de emissao e refresh de sessao.
   Concluido.
2. Definir politica de mutabilidade das roles padrao e cobrir com testes.
   Concluido: roles padrao sao customizaveis no banco; `admin:sync-roles`
   continua sendo a acao explicita para restaurar catalogo padrao.
3. Aplicar rate limit aos endpoints de autenticacao admin. Concluido.
4. Centralizar o refresh da sessao e eliminar divergencia entre React e
   storage. Concluido: ha session manager unico, publicacao de mudancas para o
   provider e teste de concorrencia de refresh.

### proxima etapa: estabilizar desempenho

Status: parcialmente concluida.

1. Medir queries e latencia com massa de contas, eventos e findings.
   Parcialmente concluido por budgets automatizados de queries em rotas
   criticas; pendente com massa real de producao.
2. Eliminar N+1 de contas, eventos e reconciliacao. Concluido para os gargalos
   identificados nesta rodada: contas, reconciliacao e listagem paginada de
   eventos.
3. Reduzir escritas de `last_seen_at`. Concluido parcialmente com janela
   configuravel; falta medir concorrencia real.
4. Adicionar budgets de desempenho. Parcialmente concluido para quantidade de
   queries; pendente para latencia.

### Fase 3: melhorar experiencia e estrutura frontend

Status: parcialmente concluida.

1. Tornar menu e rotas conscientes de permissao. Concluido.
2. Implementar lazy loading e budget de bundle. Concluido.
3. Padronizar modais, textos longos e navegacao mobile. Parcialmente concluido:
   drawer mobile e modal compartilhado foram implementados; falta auditoria
   visual autenticada.
4. Dividir paginas grandes em features testaveis. Parcialmente concluido:
   regras de acesso/governance de `CalendarAccountsPage` foram extraidas e
   testadas; pendente para `EventDetailsPage` e `ReconciliationPage`.

### Fase 4: criar cobertura de interface

Status: iniciada, mas nao concluida.

1. Adicionar testes unitarios e de integracao frontend. Parcialmente feito para
   permissoes, menu e storage de sessao.
2. Adicionar smoke E2E desktop/mobile com usuarios de perfis diferentes.
   Pendente.
3. Executar auditoria visual autenticada antes de cada release relevante.
   Pendente.
