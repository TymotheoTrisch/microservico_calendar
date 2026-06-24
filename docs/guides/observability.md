# Observabilidade

## Objetivo

A observabilidade deste servico existe para responder rapidamente:

- quem chamou
- o que foi feito
- em qual entidade
- com qual resultado
- se houve falha local ou externa

## Logs

O servico usa logs estruturados em JSON.

Campos de contexto esperados:

- `request_id`
- `correlation_id`
- `source_system`
- `operation_type`
- `entity_type`
- `entity_id`
- `provider`
- `status`
- `duration_ms`
- `error_code`
- `error_message`

## O que nao deve aparecer em log

- tokens internos
- secrets do Graph
- payload sensivel completo

## Auditoria

Operacoes relevantes sao registradas em trilha propria via `AuditTrailService`.

Casos tipicos auditados:

- criacao, update e delete de evento
- solicitacao de full sync
- solicitacao de incremental sync
- reprocessamento
- reconciliacao relevante com provider

Uso pratico:

- rastrear quem fez a acao
- medir duracao
- correlacionar erro de negocio e erro operacional

## `GET /api/sync-status`

Essa rota e a principal visao operacional HTTP do servico.

Ela resume:

- quantidade de jobs pendentes
- quantidade de jobs falhos
- ultimo job observado
- status por conta com `sync_enabled=true`
- jobs reprocessaveis

## `GET /api/events/{eventId}/telemetry`

Essa rota e a visao operacional por evento para External Partner.

Ela exige consumidor `external_partner` e scope `sync.read`, e nao chama Microsoft Graph em leitura. O objetivo e substituir consultas manuais ao banco durante suporte e diagnostico.

Ela consolida:

- evento base, inclusive soft-deleted;
- `publication`;
- `publication_diagnostics`;
- `event_link`;
- ultimos `sync_jobs` correlacionados ao evento;
- ultimos `integration_errors`;
- ultimos `audit_logs`;
- timeline local ordenada;
- `summary` com `recommended_action`.

Valores de `recommended_action`:

- `none`;
- `wait_for_worker`;
- `reprocess_failed_job`;
- `repair_missing_graph_link`;
- `check_publication_error`;
- `run_range_sync`;
- `event_already_deleted`.

O endpoint sempre sanitiza payloads, mensagens e metadados antes de responder. Nao deve retornar tokens, assinaturas, secrets, headers sensiveis nem stack traces brutos.

## Como detectar falhas comuns

### Scheduler parado

Sinais:

- `last_synced_at` envelhece para varias contas
- `pending_jobs` nao sobe, mas tambem nao aparecem novos jobs recorrentes

### Worker parado

Sinais:

- `pending_jobs` cresce
- jobs nao saem de `pending`

### Conta com erro recorrente

Sinais:

- `account_statuses[].last_job_status = failed`
- `account_statuses[].last_job_error_code` preenchido
- job correspondente aparece em `reprocessable_jobs`

### Leitura desatualizada

Sinais:

- `calendar-view` retorna `items: []` ou dado antigo
- `last_synced_at` antigo
- ultimo job falho ou fila represada

## Runbook operacional curto

### Evento interno nao refletiu no Graph

1. confirme se o evento foi persistido localmente
2. verifique criacao do sync job correspondente
3. confirme se o worker esta processando fila
4. confira erro de integracao ou retries

### Agenda nao atualiza

1. verifique `scheduler`
2. verifique `worker`
3. consulte `GET /api/sync-status`
4. se necessario, acione full ou incremental manual

### Falha de autenticacao interna

1. verifique `INTERNAL_AUTH_CONSUMERS_JSON`
2. confira se o token do cliente e o do ambiente correto
3. confirme scopes

## Recomendacoes de monitoramento

- saude dos containers `scheduler`, `worker`, `redis` e `postgres`
- backlog da fila `sync`
- idade do ultimo job concluido
- idade de `last_synced_at` por conta critica
- taxa de `401`, `403`, `422` e `5xx`
