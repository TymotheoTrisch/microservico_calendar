# Calendar Integration Service

Microservico corporativo API-only em `PHP 8.4` + `Laravel 12` para integrar calendarios internos ao Microsoft Graph, persistir um modelo canonico local e expor leitura consolidada para outros sistemas internos.

## O que este servico faz

- recebe eventos internos como `home_office`, `blackout_period`, `holiday` e eventos do consumidor `calendar_global` identificados por `source_system`
- sincroniza calendarios individuais com Microsoft Graph
- persiste eventos canonicos em PostgreSQL
- mantem um read model local para consultas rapidas
- oferece leitura organizacional por `owner_email`, `team_code` e `sector_code`

## Como ler a documentacao

- Visao geral: `docs/deploy/overview.md`
- Arquitetura: `docs/deploy/architecture.md`
- Modelo de dominio: `docs/deploy/domain-model.md`
- Guia humano da API: `docs/deploy/api-guide.md`
- Autenticacao externa OAuth2/JWT Entra ID: `docs/deploy/authentication.md`
- Sincronizacao: `docs/deploy/synchronization.md`
- Integracao Home Office: `docs/deploy/consumer-home-office.md`
- Integracao Calendario Global: `docs/deploy/consumer-calendar-global.md`
- Execucao local: `docs/deploy/local-development.md`
- Deploy Home Office: `docs/deploy/home-office-production.md`
- Deploy Calendar Global: `docs/deploy/calendar-global-production.md`
- Observabilidade: `docs/deploy/observability.md`
- Boas praticas: `docs/deploy/best-practices.md`
- OpenAPI canonico: `docs/deploy/openapi.yaml`

## Resumo operacional

- Leitura de tela deve usar o read model local, nao o Graph em tempo real.
- Timestamps operacionais de jobs, sync, auditoria, telemetry, reconciliaÃ§Ã£o, sessÃµes admin e health saem em ISO8601 UTC com `Z`; o painel converte para `VITE_ADMIN_DISPLAY_TIMEZONE` (`America/Sao_Paulo` por padrÃ£o).
- HorÃ¡rios funcionais de eventos (`starts_at`, `ends_at`, `timezone`, recorrÃªncia e payload Graph) mantÃªm a semÃ¢ntica de calendÃ¡rio e nÃ£o seguem a normalizaÃ§Ã£o operacional.
- Em PostgreSQL local, `DB_TIMEZONE` deve acompanhar `APP_TIMEZONE` para evitar gravar wall-clock local como UTC antes da serializaÃ§Ã£o operacional.
- Rotas operacionais usam exclusivamente token opaco emitido pelo proprio microservico via autenticacao local de integracao confiavel; JWT Entra `client_credentials` nao e aceito.
- Consumers, scopes e grants operacionais ficam em banco; o plano alvo reaproveita `api_consumers*` e adiciona credenciais locais por integracao.
- `owner_email` e a chave externa principal para fluxos transacionais.
- `calendar_account_id` continua existindo como identificador tecnico interno.
- O sync incremental recorrente e automatico dentro do microservico, via scheduler interno.
- Endpoints `/api/sync/...` existem para operacao administrativa, bootstrap e recuperacao.

## Subir o stack local unificado

```powershell
docker compose up -d --build
docker compose exec app php artisan migrate --force
```

Primeira carga de consumers no modelo local:

```powershell
# 1. Preencha INTERNAL_AUTH_CONSUMERS_JSON no .env
# 2. Valide e grave consumers/scopes/grants persistidos
docker compose exec -T app php artisan consumers:sync-from-config --dry-run
docker compose exec -T app php artisan consumers:sync-from-config --apply
docker compose exec -T app php artisan consumers:list
docker compose exec -T app php artisan consumers:show calendar_global
```

O JSON de bootstrap precisa conter `consumer_id`, `entra_app_id`, `source_system`, `enabled`, `scopes`, `allow_all_accounts`, `allowed_owner_emails`, `allowed_team_codes`, `allowed_sector_codes`, `allowed_event_sources` e `allowed_operations`. Depois do `--apply`, o runtime usa o banco como fonte principal.

Primeira carga do painel administrativo:

```powershell
# 1. Configure ADMIN_ENTRA_* e VITE_ADMIN_ENTRA_* no .env/backend e frontend/admin/.env
# 2. Rode migrations e sincronize roles padrao
docker compose exec -T app php artisan migrate --force
docker compose exec -T app php artisan admin:sync-roles

# 3. Cadastre o primeiro usuario administrativo local
docker compose exec -T app php artisan admin:bootstrap-user --email=admin@empresa.com --name="Admin Empresa" --password="<senha-forte>" --role=platform_admin --active=1
```

O painel separa acesso tecnico de contas Outlook. `admin_users` permanece como login local/bootstrap e emergencia; `calendar_accounts` representam os usuarios/contas Outlook reais do microservico. O login Microsoft Entra ID humano usa o email do token para localizar `calendar_accounts.owner_email`, exige `panel_access_enabled=true`, `panel_access_status=active` e perfil de calendario na propria conta. O token opaco de sessao fica em `admin_sessions`, pode ser renovado por `POST /api/admin/auth/refresh` e revogado por logout, por `/api/admin/security/sessions/{id}/revoke` ou automaticamente quando o acesso/perfil da Conta Outlook e alterado.

Se um usuario estiver com `must_change_password=true`, a Admin API retorna `PASSWORD_CHANGE_REQUIRED` para rotas operacionais ate que `POST /api/admin/auth/change-password` atualize a senha. A troca exige senha atual, senha forte, confirmacao, limpa a flag e revoga outras sessoes do mesmo usuario.

Comandos uteis de seguranca administrativa:

```powershell
docker compose exec -T app php artisan admin:sync-roles
docker compose exec -T app php artisan admin:list-users
docker compose exec -T app php artisan admin:bootstrap-user --email=admin@empresa.com --name="Admin Empresa" --password="<nova-senha>" --role=platform_admin --active=1 --must-change-password
```

No Swagger, o botao Authorize aceita Bearer token, mas o token correto depende da rota: use token opaco de sessao admin para `/api/admin/*`; para rotas operacionais, use token opaco do microservico via `/api/auth/token`. `POST /api/auth/service-login` permanece apenas como alias legado/deprecated para integracoes tecnicas. JWT Entra `client_credentials` de consumidor nao e aceito nas rotas operacionais. Token humano SSO e trocado por sessao em `/api/admin/auth/entra-login`; token Microsoft Graph serve somente para chamadas diretas ao Graph. O painel possui diagnostico em `/admin/security/jwt`, que nao grava nem exibe o token bruto.

O painel administrativo consome somente `/api/admin/*`. Acoes operacionais disponiveis incluem detalhe e reprocessamento de jobs, sync full/incremental/range por conta, recover de conta, reprocessamento de operacao falha de evento, job de reidratacao e reconciliaÃ§Ã£o operacional. Reparos de publicacao que possam recriar ou sobrescrever estado Graph sem prova segura retornam bloqueio operacional, nao executam mutacao cega.

Governanca funcional de calendario fica em `calendar_accounts`: `panel_access_enabled`, `panel_access_status` e `calendar_access_profile_id`. A tela principal de usuarios/calendarios e **Contas Outlook**. Nao e necessario criar um `admin_user` para cada Outlook, e a tela **Acesso local/bootstrap** nao exibe nem altera perfis de calendario. `platform_admin` local continua tendo acesso tecnico global, mas nao aparece como perfil de calendario. O perfil `calendar_global_access` concede escopo global de calendario para uma Conta Outlook habilitada.

ReconciliaÃ§Ã£o local de eventos:

```powershell
docker compose exec -T app php artisan calendar:reconcile-events --dry-run --limit=100
docker compose exec -T app php artisan calendar:reconcile-events --apply --limit=100
docker compose exec -T app php artisan calendar:reconcile-events --apply --auto-repair --severity=error
```

O comando e o painel detectam divergencias locais e sÃ³ executam aÃ§Ãµes seguras: reprocessar job falho, reidratar evento ou agendar sync range. RecriaÃ§Ã£o cega no Graph, delete sem link ativo e sobrescrita sem correlaÃ§Ã£o segura permanecem bloqueados. O scheduler de reconciliaÃ§Ã£o Ã© controlado por `RECONCILIATION_SCHEDULER_ENABLED`, `RECONCILIATION_SCHEDULER_INTERVAL_MINUTES`, `RECONCILIATION_BATCH_SIZE` e `RECONCILIATION_AUTO_REPAIR_ENABLED`.

Validacoes iniciais:

```powershell
curl http://localhost:48080/api/health/live
curl http://localhost:48080/api/health/ready
curl http://localhost:48080/swagger
curl http://localhost:48080/swagger/openapi.yaml
```

pgAdmin local:

```powershell
docker compose up -d pgadmin
```

- URL: `http://localhost:5050`
- Host PostgreSQL no pgAdmin: `postgres`
- Porta interna: `5432`
- Database, usuario e senha: valores de `DB_DATABASE`, `DB_USERNAME` e `DB_PASSWORD` no `.env`

O ambiente local usa `.env` e habilita `home_office` e `calendar_global` no mesmo microservico. Os arquivos `*.production*` continuam como referencia de deploy, nao como fluxo principal de desenvolvimento.

## Rotas principais

Leitura operacional, escrita principal de eventos, acoes Graph, telemetry operacional e sync administrativo aceitam token local do microservico. Para acoes de lider/usuario, use `grant_type=trusted_application_user`; `source_system` e contexto/auditoria, nao a fronteira primaria de permissao.

- `GET /api/health/live`
- `GET /api/health/ready`
- `POST /api/events`
- `PATCH /api/events/{eventId}`
- `DELETE /api/events/{eventId}` (`calendar_global` com `event_link` Graph ativo retorna `202` e so aplica soft delete local apos sucesso do worker Graph)
- `GET /api/events`
- `GET /api/events/{eventId}`
- `GET /api/events/{eventId}/telemetry` (`calendar_global` e `home_office`, scope `sync.read` e operacao `telemetry.read`; telemetria operacional local sem chamada Graph)
- `GET /api/calendar-view`
- `POST /api/events/{eventId}/respond` (acao Graph em evento `calendar_global`; exige link Graph ativo, mailbox dona como attendee, nao organizer/unrelated, RSVP permitido e operacao `events.respond`)
- `POST /api/events/{eventId}/cancel` (acao Graph de organizador; exige operacao `events.cancel`)
- `POST /api/events/{eventId}/forward` (acao Graph/Outlook; exige link Graph ativo e mailbox dona como organizer/attendee, sem alterar `attendees` localmente, e operacao `events.forward`)
- `GET /api/sync-status`
- `DELETE /api/sync/accounts/{calendarAccountId}`
- `POST /api/sync/accounts/{calendarAccountId}/full`
- `POST /api/sync/accounts/{calendarAccountId}/incremental`
- `POST /api/sync/jobs/{syncJobId}/reprocess`
- `GET /swagger`
- `GET /swagger/openapi.yaml`

## Historico tecnico

Os documentos em `docs/deploy/architecture/` continuam relevantes como historico de implementacao e auditoria, mas nao sao mais a porta de entrada principal para onboarding ou integracao.
