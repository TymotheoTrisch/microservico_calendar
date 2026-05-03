# Fase 2 - Nucleo Canonico de Dominio e Contratos

## Escopo implementado

Esta fase define o nucleo canonico interno para eventos e sincronizacao, com persistencia em PostgreSQL e endpoints REST base. Nao existe integracao real com Microsoft Graph nesta etapa.

## Entidades de dominio (camada `Domain`)

- `CalendarAccount`: conta/calendario integrado de um owner interno.
- `CalendarEvent`: evento canonico interno com UUID, tipo, autoridade, origem, intervalo, estado e metadados.
- `EventLink`: vinculo entre evento canonico e identificador de provider.
- `SyncJob`: registro de execucoes de sincronizacao e seus resultados.
- `SyncCheckpoint`: checkpoint de sincronizacao por provider/chave.
- `AuditLog`: registro de rastreabilidade operacional.
- `IntegrationError`: falhas de integracao e estado de resolucao.

## Politica de autoridade por tipo de evento

- `home_office` -> `internal_system`
- `holiday` -> `microsoft_graph_precedence`
- `blackout_period` -> `internal_optional_publication`
- `personal_event` -> `external_source`

Implementacao: [`EventAuthorityPolicy.php`](/c:/PROJETOS/calendar/app/Domain/CalendarEvent/Policies/EventAuthorityPolicy.php)

## Tabelas e finalidade

- `calendar_accounts`: cadastro de contas/calendarios integrados e status de sincronizacao.
- `calendar_events`: fonte canonica de eventos internos; inclui `event_type`, `authority`, `source_system`, intervalo temporal, status e `soft delete`.
- `event_links`: mapeamento provider/evento externo por evento interno.
- `sync_jobs`: historico de jobs de sync com contadores e erro.
- `sync_checkpoints`: token/ponteiro de progresso de sincronizacao por provider.
- `audit_logs`: trilha de auditoria operacional.
- `integration_errors`: erros de integracao com retry e resolucao.

## Contratos de aplicacao

- Repositorios:
  - [`CalendarEventRepositoryInterface.php`](/c:/PROJETOS/calendar/app/Application/Contracts/CalendarEventRepositoryInterface.php)
  - [`SyncJobRepositoryInterface.php`](/c:/PROJETOS/calendar/app/Application/Contracts/SyncJobRepositoryInterface.php)
- DTOs internos:
  - `CreateCalendarEventInput`
  - `UpdateCalendarEventInput`
  - `CalendarEventQueryFilters`
  - `CanonicalCalendarEvent`
  - `CalendarViewOutput`
  - `SyncStatusOutput`

## Endpoints internos da fase

- `POST /api/events`
- `PATCH /api/events/{id}`
- `DELETE /api/events/{id}` (soft delete)
- `GET /api/events`
- `GET /api/calendar-view`
- `GET /api/sync-status`

Todos os endpoints de negocio usam autenticacao interna (`internal.auth`). Endpoints de health permanecem publicos.

## Decisoes relevantes

- IDs UUID em todas as entidades principais.
- `DELETE /api/events` sem remocao fisica.
- Dominio desacoplado de Eloquent/Graph.
- Persistencia concreta isolada em `Infrastructure/Persistence`.
