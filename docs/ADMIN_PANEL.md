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
- O teste de token operacional fica disponivel em producao para usuarios com
  `admin.tokens.manage`.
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
ADMIN_BOOTSTRAP_EMAIL=<email-admin-emergencial>
ADMIN_BOOTSTRAP_NAME="Calendar Admin"
ADMIN_BOOTSTRAP_PASSWORD_HASH=<hash-bcrypt-da-senha>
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

Por seguranca, o backend tambem protege essa rota com `admin.tokens.manage`, rate limit proprio, auditoria e a flag `ADMIN_OPERATIONAL_TOKEN_TEST_ENABLED`. Em `APP_ENV=production`, a ferramenta fica disponivel para suporte interno autorizado; desligue a flag apenas quando a operacao precisar suspender temporariamente esse teste.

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


## Governanca tecnica do painel

O painel administrativo e uma SPA React em `frontend/admin`, servida separadamente da Admin API Laravel em `/api/admin/*`. A interface organiza operacao, suporte e seguranca em telas especializadas, mas a autorizacao definitiva permanece no backend por `admin.auth` e `admin.permission`. O frontend usa permissao de rota e permissao de menu apenas para orientar a navegacao e reduzir a exposicao visual de acoes indisponiveis.

A arquitetura do painel segue tres limites principais. A pasta `src/api` concentra chamadas HTTP e normalizacao de erro, sempre usando o cliente compartilhado. A pasta `src/features` agrupa componentes e regras reutilizaveis por dominio, como eventos, contas, calendario e autorizacao. A pasta `src/shared` guarda componentes transversais, formatadores e estados reutilizaveis. Paginas em `src/pages` devem compor esses blocos e evitar concentrar regras complexas de negocio.

As respostas relevantes da Admin API devem ser validadas na fronteira do frontend com schemas TypeScript/Zod quando houver risco de contrato externo inconsistente. Erros de contrato devem ser tratados como falha operacional clara, com mensagem acionavel para suporte. Erros de API devem preservar `request_id`, `error_code`, mensagem e detalhes sanitizados para permitir diagnostico interno sem expor tokens, secrets ou payloads sensiveis.

O painel usa sessao administrativa separada da autenticacao operacional. A sessao preferencial e baseada em cookie `HttpOnly`, enviada com `withCredentials`; tokens Microsoft Entra, tokens Graph, client secrets e tokens operacionais nao devem ser persistidos no browser. `sessionStorage` pode guardar apenas estado nao sensivel, como caminho de retorno pos-login, quando necessario.

As telas devem ser densas, previsiveis e orientadas a operacao. Listagens precisam carregar resumos leves, manter paginacao no backend e abrir detalhes sob demanda para payloads grandes. Telas como Eventos, Jobs, Reconciliacao, Integration Errors e Audit Logs devem priorizar filtros claros, estados de erro legiveis, request IDs e caminhos objetivos de reprocessamento ou investigacao.

## Qualidade e desempenho

O painel deve preservar lazy loading de rotas, budget de bundle e componentes compartilhados para tabelas, filtros, modais e estados de erro. Paginas grandes devem ser divididas gradualmente em features testaveis quando acumularem regra de acesso, transformacao de payload, filtros ou modais complexos.

Listagens administrativas devem evitar consultas por item no backend. Para contas, eventos, jobs, reconciliacao e auditoria, a Admin API deve retornar dados de lista ja agregados o suficiente para a tela, deixando payloads caros e metadados extensos para endpoints de detalhe. O frontend nao deve compensar filtros ausentes carregando grandes volumes para filtrar no browser.

Testes recomendados para evolucao do painel incluem validacao de permissoes de menu e rotas, schemas de contrato, estados de erro, modais com texto longo, refresh de sessao, chamadas concorrentes e smoke visual autenticado em desktop e mobile. Antes de release relevante, valide login, dashboard, consumers, contas, eventos, calendario, jobs, erros de integracao, auditoria, reconciliacao e seguranca.

## Riscos operacionais a observar

O painel depende de worker e scheduler para varias acoes aparentarem progresso real. Reprocessamento de job, full sync, incremental sync, range sync, recover, reidratacao e acoes Graph podem ser aceitos pela API, mas so concluem quando a fila `sync` esta ativa. A interface deve diferenciar operacao aceita, pendente, processando, concluida, falha e em retry.

Payloads exibidos em Jobs, Integration Errors, Telemetry e Audit Logs devem continuar sanitizados pelo backend. A interface pode melhorar legibilidade e exportacao de diagnostico, mas nao deve tentar dessanitizar dados nem exibir headers sensiveis. Qualquer ferramenta de inspecao de token deve permanecer restrita, auditada e sem persistir token bruto.

As telas de seguranca e consumers alteram configuracoes sensiveis. Criacao de credencial deve exibir o `client_secret` bruto somente no momento da criacao; depois disso o painel deve mostrar apenas identificador, hint, status e metadados seguros. Desativar consumer, credencial, usuario, role ou perfil deve deixar claro o impacto operacional antes da confirmacao.
