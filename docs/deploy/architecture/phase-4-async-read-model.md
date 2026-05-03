# Fase 4 - Assincrono Completo e Leitura Consolidada Local

## Escopo implementado

Esta fase completa o modo assincrono operacional com Redis Queue + workers, adiciona full sync inicial e incremental com checkpoint por conta, e publica leitura consolidada local sem dependencia de chamadas online ao Graph.

## Operacao assincrona

- Novos servicos no `docker-compose`:
  - `worker`: `queue:work redis --queue=sync,default --sleep=1 --tries=5 --backoff=5`
  - `scheduler`: `schedule:work`
- Jobs novos:
  - `DispatchFullSyncForCalendarAccountJob`
  - `DispatchIncrementalSyncForCalendarAccountJob`
  - `DispatchReprocessSyncJob`
- Deduplicacao/confiabilidade:
  - lock Redis por conta + modo de sync
  - bloqueio de jobs ativos repetidos por tipo+conta (`pending|processing`)
  - reprocessamento cria novo `sync_job`, preservando historico

## Full sync e incremental

- Full sync inicial usa janela configuravel (`SYNC_FULL_LOOKBACK_DAYS`) e grava checkpoint final.
- Incremental usa token de checkpoint por `provider + calendar_account_id` (chave `calendar_account:{id}`).
- Persistencia operacional:
  - `sync_jobs`: estado, contadores, erro e `checkpoint_token`
  - `sync_checkpoints`: token atual, `synced_at`, metadata
  - `audit_logs` e `integration_errors` para falhas relevantes
- Escopo de ingestao nesta fase:
  - `personal_event`
  - `holiday`

## Read model consolidado

- Tabela nova: `calendar_event_read_models`
- Fonte para leitura por usuario/periodo/equipe/setor:
  - filtros por `calendar_account_id`, `owner_email`, `team_code`, `sector_code`, periodo
- Sem chamadas online ao Graph para leitura.
- Atualizacao do read model:
  - projeção em create/update/delete locais
  - projeção durante sync full/incremental

## Endpoints

- Leitura consolidada expandida:
  - `GET /api/calendar-view` (filtros opcionais: `calendar_account_id`, `owner_email`, `team_code`, `sector_code`)
  - `GET /api/sync-status` (inclui `account_statuses` e `reprocessable_jobs`)
- Administracao de sync:
  - `POST /api/sync/accounts/{calendarAccountId}/full`
  - `POST /api/sync/accounts/{calendarAccountId}/incremental`
  - `POST /api/sync/jobs/{syncJobId}/reprocess`
- Restricao: somente consumidor `calendar_global` pode executar endpoints administrativos.

## Fora do escopo desta fase

- reconciliacao completa de feriados
- logica final de `blackout_period`
- estrategia final de autorizacao por escopos
