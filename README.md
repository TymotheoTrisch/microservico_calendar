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
- Toda chamada protegida deve usar `Authorization: Bearer <jwt>` emitido pelo Microsoft Entra ID via `client_credentials`.
- Consumers, scopes e grants operacionais ficam em banco; `INTERNAL_AUTH_CONSUMERS_JSON` serve para bootstrap/sincronizacao inicial via `php artisan consumers:sync-from-config --apply`.
- `owner_email` e a chave externa principal para fluxos transacionais.
- `calendar_account_id` continua existindo como identificador tecnico interno.
- O sync incremental recorrente e automatico dentro do microservico, via scheduler interno.
- Endpoints `/api/sync/...` existem para operacao administrativa, bootstrap e recuperacao.

## Subir o stack local unificado

```powershell
docker compose up -d --build
docker compose exec app php artisan migrate --force
```

Primeira carga de consumers Entra JWT:

```powershell
# 1. Preencha ENTRA_TENANT_ID, ENTRA_EXPECTED_AUDIENCE e INTERNAL_AUTH_CONSUMERS_JSON no .env
# 2. Valide e grave consumers/scopes/grants persistidos
docker compose exec -T app php artisan consumers:sync-from-config --dry-run
docker compose exec -T app php artisan consumers:sync-from-config --apply
docker compose exec -T app php artisan consumers:list
docker compose exec -T app php artisan consumers:show calendar_global
```

O JSON de bootstrap precisa conter `consumer_id`, `entra_app_id`, `source_system`, `enabled`, `scopes`, `allow_all_accounts`, `allowed_owner_emails`, `allowed_team_codes`, `allowed_sector_codes`, `allowed_event_sources` e `allowed_operations`. Depois do `--apply`, o runtime usa o banco como fonte principal.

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

- `GET /api/health/live`
- `GET /api/health/ready`
- `POST /api/events`
- `PATCH /api/events/{eventId}`
- `DELETE /api/events/{eventId}` (`calendar_global` com `event_link` Graph ativo retorna `202` e so aplica soft delete local apos sucesso do worker Graph)
- `GET /api/events`
- `GET /api/events/{eventId}`
- `GET /api/events/{eventId}/telemetry` (`calendar_global`, scope `sync.read`; telemetria operacional local sem chamada Graph)
- `GET /api/calendar-view`
- `POST /api/events/{eventId}/respond` (somente `calendar_global`; exige link Graph ativo, mailbox dona como attendee, nao organizer/unrelated, e RSVP permitido)
- `POST /api/events/{eventId}/cancel`
- `POST /api/events/{eventId}/forward` (somente `calendar_global`; encaminha convite pelo Graph/Outlook, exige link Graph ativo e mailbox dona como organizer/attendee, sem alterar `attendees` localmente)
- `GET /api/sync-status`
- `DELETE /api/sync/accounts/{calendarAccountId}`
- `POST /api/sync/accounts/{calendarAccountId}/full`
- `POST /api/sync/accounts/{calendarAccountId}/incremental`
- `POST /api/sync/jobs/{syncJobId}/reprocess`
- `GET /swagger`
- `GET /swagger/openapi.yaml`

## Historico tecnico

Os documentos em `docs/deploy/architecture/` continuam relevantes como historico de implementacao e auditoria, mas nao sao mais a porta de entrada principal para onboarding ou integracao.
