# Fase 3 - Integracao Microsoft Graph e Fluxo Home Office

## Escopo implementado

Esta fase ativa a integracao real com Microsoft Graph em camada dedicada e conecta o fluxo de `home_office` aos jobs assincronos de escrita externa, sem alterar o contrato publico dos endpoints da Fase 2.

## Arquitetura da integracao

- Auth: `app/Integrations/MicrosoftGraph/Auth`
  - `MicrosoftGraphClientCredentialsProvider`
  - `MicrosoftGraphServiceClientFactory`
- Clients: `app/Integrations/MicrosoftGraph/Clients`
  - `MicrosoftGraphCalendarClient`
  - `GraphRetryExecutor`
  - `GraphRateLimitGuard`
  - `GraphExceptionClassifier`
- DTOs: `app/Integrations/MicrosoftGraph/DTOs`
  - requests e responses tipados da integracao
- Mappers: `app/Integrations/MicrosoftGraph/Mappers`
  - conversao canonicos <-> payload Graph
- Exceptions: `app/Integrations/MicrosoftGraph/Exceptions`
  - tipos especificos para auth, timeout, rate limit, falha transitoria e falha permanente

Nenhuma camada fora de `Integrations/MicrosoftGraph` manipula contrato bruto do provider.

## Fluxo home_office (write path)

1. `POST/PATCH/DELETE /api/events` persistem o evento canonico localmente.
2. Para `event_type=home_office` com `source_system=home_office`, o handler agenda `sync_job` pendente.
3. O scheduler enfileira job especifico:
   - `DispatchCreateHomeOfficeGraphEventJob`
   - `DispatchUpdateHomeOfficeGraphEventJob`
   - `DispatchDeleteHomeOfficeGraphEventJob`
4. O job executa a operacao externa via `HomeOfficeGraphSyncOperationService`.
5. O resultado atualiza:
   - `event_links` (`linked`, `updated`, `deleted`)
   - `sync_jobs` (`pending`, `processing`, `completed`, `failed`)
   - `audit_logs` e `integration_errors` quando necessario

## Regras e decisoes aplicadas

- `calendar_account_id` obrigatorio para `home_office`.
- escrita no Graph somente por fila/jobs (sem chamada sincronica no request HTTP).
- idempotencia basica:
  - lock Redis por `event_id + operacao`
  - verificacao de estado de vinculo externo antes de recriar/duplicar
- retry/backoff para falhas transitorias, timeout e 429 com suporte a `Retry-After`.
- rate limiting interno por `source_system + account` antes da chamada ao provider.
- exclusao externa preserva o vinculo em `event_links` com `link_status=deleted`.

## Contratos internos adicionados

- `GraphEventProviderInterface`
- `CalendarAccountRepositoryInterface`
- `EventLinkRepositoryInterface`
- `SyncJobWriteRepositoryInterface`
- `AuditLogRepositoryInterface`
- `IntegrationErrorRepositoryInterface`

## Fora do escopo desta fase

- sync incremental completo
- reconciliacao completa de feriados
- fluxo completo de `blackout_period`
- endurecimento final de autorizacao por escopo
