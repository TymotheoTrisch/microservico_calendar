# Publication diagnostics

Este documento explica como usar `publication` e `publication_diagnostics` para diagnosticar a publicacao e a sincronizacao de eventos com o Microsoft Graph.

As leituras de evento nao chamam o Microsoft Graph. Os dois blocos sao calculados com dados locais, principalmente `event_links`, `sync_jobs` e `integration_errors`.

## Diferenca entre `publication` e `publication_diagnostics`

`publication` e o resumo publico do estado de publicacao do evento. Ele responde rapidamente se o evento esta pendente, publicado, falhou ou foi removido no Graph.

`publication_diagnostics` e a telemetria operacional consolidada. Ele mostra como o sistema chegou naquele estado: link Graph encontrado, ultimo job relacionado, erro sanitizado, contagem de historico e flags de inconsistencia.

O campo `state` prioriza o estado do vinculo Graph quando existe `event_link` ativo ou deletado. Por isso um evento pode aparecer com `state=linked` e, ao mesmo tempo, ter `operation_state=failed` para uma atualizacao, cancelamento, resposta ou encaminhamento recente. Nesses casos, o link atual ainda existe, mas a ultima operacao solicitada precisa de atencao.

Use `publication` para tela e decisao simples. Use `publication_diagnostics` para suporte, auditoria e troubleshooting.

## Campos de `publication`

| Campo | Descricao |
| --- | --- |
| `provider` | Provedor da publicacao, normalmente `microsoft_graph`. |
| `status` | Estado resumido da publicacao: `pending`, `processing`, `linked`, `updated`, `failed`, `retrying`, `deleted` ou `not_applicable`. |
| `provider_event_id` | ID oficial do evento no Graph quando existe link ou historico. O valor vem de `event_links.provider_event_id`. |
| `last_synced_at` | Ultimo momento conhecido de sincronizacao/publicacao bem-sucedida. |
| `last_attempted_at` | Ultima tentativa de job relacionada ao evento. |
| `job_id` | ID do ultimo `sync_job` relacionado ao evento quando nao ha link Graph suficiente para resolver sozinho. |
| `job_type` | Tipo do job, por exemplo `graph_calendar_global_create`, `graph_calendar_global_update`, `graph_calendar_global_delete` ou `graph_calendar_global_cancel`. |
| `error_code` | Codigo do erro persistido, por exemplo `GRAPH_PERMANENT_ERROR` ou `GRAPH_RATE_LIMITED`. |
| `error_message` | Mensagem de erro sanitizada. Nao deve conter tokens, assinaturas, headers sensiveis ou stack trace bruto. |
| `retryable` | Indica se o erro conhecido pode ser tentado novamente. |

## Campos de `publication_diagnostics`

| Campo | Descricao |
| --- | --- |
| `state` | Estado operacional consolidado do evento. |
| `graph_link_status` | Estado local do link Graph: `linked`, `updated`, `deleted`, `missing` ou `null`. |
| `provider_event_id` | ID oficial do Graph salvo em `event_links.provider_event_id`, quando existir. |
| `last_job_id` | Ultimo job Graph encontrado por `sync_jobs.payload.event_id` ou `sync_jobs.payload.calendar_event_id`. |
| `last_job_type` | Tipo do ultimo job relacionado. |
| `last_job_status` | Status do ultimo job: `pending`, `processing`, `completed`, `failed` ou `null`. |
| `last_attempted_at` | Horario da ultima tentativa relacionada ao evento. |
| `last_success_at` | Horario do ultimo sucesso conhecido. |
| `retry_count` | Quantidade de tentativas/retries conhecidos no ultimo job ou historico local. |
| `error_code` | Codigo de erro operacional mais relevante. |
| `error_message` | Mensagem sanitizada do erro mais relevante. |
| `retryable` | Indica se o erro atual deve permitir nova tentativa. |
| `sync_history_count` | Quantidade de jobs/historico local correlacionado ao evento. |
| `operation_state` | Estado da ultima operacao acionavel: `pending`, `processing`, `failed`, `retrying` ou `null`. |
| `operation_type` | Tipo do ultimo job Graph relacionado, por exemplo `graph_calendar_global_update`, `graph_calendar_global_cancel`, `graph_calendar_global_respond` ou `graph_calendar_global_forward`. |
| `operation_job_id` | ID do job da ultima operacao Graph relacionada. |
| `operation_job_status` | Status bruto do job da ultima operacao: `pending`, `processing`, `completed`, `failed` ou `null`. |
| `operation_last_attempted_at` | Horario da ultima tentativa da operacao. |
| `operation_error_code` | Codigo de erro da operacao quando ela esta falha/retryable. |
| `operation_error_message` | Mensagem sanitizada da operacao quando ela esta falha/retryable. |
| `operation_retryable` | Indica se a falha operacional atual permite nova tentativa. |
| `flags` | Alertas locais que indicam ausencia de link/job ou inconsistencia. |

## Estados

| Estado | Significado |
| --- | --- |
| `pending` | Um job Graph foi criado, mas ainda nao comecou a processar. |
| `processing` | O job Graph esta em execucao. |
| `linked` | O evento tem vinculo Graph ativo e `event_links.provider_event_id` esta disponivel. |
| `updated` | O evento tem vinculo Graph ativo e o ultimo estado conhecido indica atualizacao bem-sucedida. |
| `deleted` | O vinculo/evento Graph foi marcado como deletado localmente. |
| `failed` | A ultima tentativa falhou e nao ha retry pendente conhecido. |
| `retrying` | A falha e retryable ou existe tentativa pendente apos erro. |
| `inconsistent` | Os dados locais se contradizem. Exemplo: job `completed` sem `event_link` Graph. |
| `not_applicable` | O evento nao exige publicacao Graph ou nao ha diagnostico aplicavel. |

## Flags

| Flag | Significado |
| --- | --- |
| `orphan` | Evento Calendar Global sem link Graph e sem job Graph correlacionado. Precisa de investigacao operacional. |
| `missing_graph_link` | Nao existe `event_link` Graph ativo/historico para o evento. |
| `missing_graph_job` | Nao foi encontrado job Graph por `payload.event_id` ou `payload.calendar_event_id`. |
| `completed_job_without_graph_link` | Existe job `completed`, mas nao existe `event_link`. O estado esperado seria ter `provider_event_id`. |
| `pending_operation` | Existe operacao Graph recente aguardando worker, mesmo que o link atual esteja saudavel. |
| `processing_operation` | Existe operacao Graph recente em execucao, mesmo que o link atual esteja saudavel. |
| `failed_operation` | Existe operacao Graph recente com falha nao retryable, mesmo que o link atual esteja saudavel. |
| `retrying_operation` | Existe operacao Graph recente com falha retryable ou retry esperado. |

## Troubleshooting

| Estado | Causa provavel | Acao recomendada |
| --- | --- | --- |
| `pending` | Job criado e aguardando worker. | Verificar `docker compose logs worker` e backlog da fila `sync`. |
| `processing` | Worker esta executando ou job ficou preso em execucao. | Verificar logs do worker e idade do job. Se estiver travado, avaliar reprocessamento operacional. |
| `linked` | Publicacao Graph concluida e link ativo existe. | Nenhuma acao. Use `provider_event_id` para correlacao com Graph. |
| `updated` | Evento publicado e atualizado no Graph. | Nenhuma acao, salvo se dados de tela estiverem defasados; nesse caso validar read model/sync. |
| `deleted` | Link Graph marcado como deletado. | Confirmar se a exclusao era esperada. Para Calendar Global com participantes, conferir se foi usado DELETE com `force_delete=true` ou `/cancel`. |
| `failed` | Erro permanente Graph, validacao insuficiente ou falha operacional sem retry. | Ler `error_code` e `error_message`, corrigir a causa e reprocessar/atualizar o evento. |
| `retrying` | Erro retryable, rate limit ou tentativa pendente apos falha. | Aguardar backoff/retry ou acionar recuperacao se a causa ja foi corrigida. |
| `inconsistent` | Job completou sem criar/atualizar `event_link`. | Investigar logs do worker e dados de `sync_jobs`; o evento pode precisar de reprocessamento ou reidratacao. |
| `not_applicable` | Evento importado do Outlook, Home Office/Blackout/Holiday sem publicacao Graph, ou sem telemetria aplicavel. | Confirmar `source_system`. Para Calendar Global com flag `orphan`, investigar ausencia de job/link. |

Quando `state=linked` ou `state=updated`, confira tambem `operation_state`:

| `operation_state` | Causa provavel | Acao recomendada |
| --- | --- | --- |
| `pending` | PATCH, DELETE, respond, cancel ou forward foi aceito e ainda aguarda worker. | Acompanhar worker/scheduler e consultar novamente o evento. |
| `processing` | Worker esta executando a operacao. | Verificar logs se permanecer assim por muito tempo. |
| `failed` | O link antigo continua valido, mas a ultima operacao falhou. | Corrigir a causa em `operation_error_message` e reprocessar/reenviar a acao adequada. |
| `retrying` | A ultima operacao falhou de forma retryable. | Aguardar backoff ou recuperar rate limit se aplicavel. |
| `null` | Nao ha operacao acionavel pendente/processando/falhada. | Usar `state` e `graph_link_status` como diagnostico principal. |

Em telas administrativas, `summary.has_failed_operation` representa falha ativa. Quando existir um erro de integracao antigo, mas um job posterior tiver concluido com sucesso, a API deve expor `has_residual_failure=true`, `failure_state=residual` e manter `has_failed_operation=false`. Esse caso e historico operacional para auditoria/troubleshooting, nao uma acao imediata de reparo.

## Exemplos

### Evento pendente

```json
{
  "publication": {
    "provider": "microsoft_graph",
    "status": "pending",
    "provider_event_id": null,
    "job_id": "11111111-1111-4111-8111-111111111111",
    "job_type": "graph_calendar_global_create"
  },
  "publication_diagnostics": {
    "state": "pending",
    "graph_link_status": "missing",
    "provider_event_id": null,
    "last_job_id": "11111111-1111-4111-8111-111111111111",
    "last_job_type": "graph_calendar_global_create",
    "last_job_status": "pending",
    "flags": ["missing_graph_link"]
  }
}
```

### Evento publicado

```json
{
  "publication": {
    "provider": "microsoft_graph",
    "status": "linked",
    "provider_event_id": "AAMkAGExampleGraphEventId",
    "last_synced_at": "2026-04-28T14:10:00-03:00"
  },
  "publication_diagnostics": {
    "state": "linked",
    "graph_link_status": "linked",
    "provider_event_id": "AAMkAGExampleGraphEventId",
    "last_job_status": "completed",
    "operation_state": null,
    "operation_type": "graph_calendar_global_create",
    "operation_job_status": "completed",
    "sync_history_count": 1,
    "flags": []
  }
}
```

### Evento publicado com update pendente

```json
{
  "publication_diagnostics": {
    "state": "linked",
    "graph_link_status": "linked",
    "provider_event_id": "AAMkAGExampleGraphEventId",
    "operation_state": "pending",
    "operation_type": "graph_calendar_global_update",
    "operation_job_status": "pending",
    "flags": ["pending_operation"]
  }
}
```

### Evento publicado com cancelamento falho

```json
{
  "publication_diagnostics": {
    "state": "linked",
    "graph_link_status": "linked",
    "provider_event_id": "AAMkAGExampleGraphEventId",
    "operation_state": "failed",
    "operation_type": "graph_calendar_global_cancel",
    "operation_error_code": "GRAPH_PERMANENT_ERROR",
    "operation_error_message": "Microsoft Graph rejected the cancel request.",
    "operation_retryable": false,
    "flags": ["failed_operation"]
  }
}
```

### Erro permanente Graph

```json
{
  "publication": {
    "provider": "microsoft_graph",
    "status": "failed",
    "error_code": "GRAPH_PERMANENT_ERROR",
    "error_message": "TimeZoneNotSupportedException: A valid TimeZone value must be specified.",
    "retryable": false
  },
  "publication_diagnostics": {
    "state": "failed",
    "graph_link_status": "missing",
    "last_job_status": "failed",
    "error_code": "GRAPH_PERMANENT_ERROR",
    "error_message": "TimeZoneNotSupportedException: A valid TimeZone value must be specified.",
    "retryable": false,
    "flags": ["missing_graph_link"]
  }
}
```

### Timezone invalido

Um timezone invalido como `America/Sao Paulo` deve ser rejeitado por validacao de entrada quando possivel. Se um payload antigo chegou ao Graph antes da validacao, o diagnostico tende a aparecer como:

```json
{
  "publication_diagnostics": {
    "state": "failed",
    "error_code": "GRAPH_PERMANENT_ERROR",
    "error_message": "TimeZoneNotSupportedException: A valid TimeZone value must be specified.",
    "retryable": false
  }
}
```

Use `America/Sao_Paulo`.

### Evento sem `event_link`

```json
{
  "publication_diagnostics": {
    "state": "not_applicable",
    "graph_link_status": "missing",
    "provider_event_id": null,
    "last_job_id": null,
    "flags": ["orphan", "missing_graph_link", "missing_graph_job"]
  }
}
```

Para `source_system=calendar_global`, esse caso merece investigacao porque o evento deveria ter job ou link de publicacao.

### Job completed sem link

```json
{
  "publication_diagnostics": {
    "state": "inconsistent",
    "graph_link_status": "missing",
    "last_job_status": "completed",
    "flags": ["completed_job_without_graph_link", "missing_graph_link"]
  }
}
```

Esse estado indica que o job terminou, mas o vinculo Graph nao foi persistido. Verifique os logs do worker no horario do job.

### Evento deletado

```json
{
  "publication": {
    "provider": "microsoft_graph",
    "status": "deleted",
    "provider_event_id": "AAMkAGExampleGraphEventId"
  },
  "publication_diagnostics": {
    "state": "deleted",
    "graph_link_status": "deleted",
    "provider_event_id": "AAMkAGExampleGraphEventId",
    "flags": []
  }
}
```

### Evento importado direto do Outlook

Eventos criados diretamente no Outlook continuam sendo fonte externa e normalmente entram como `source_system=microsoft_graph`. Eles podem ter `publication_diagnostics.state=not_applicable`, porque nao exigem job de publicacao do Calendar Global. O identificador Graph oficial continua sendo `event_links.provider_event_id`.

## Consultas uteis

```http
GET /api/events/{id}
```

Use para diagnosticar um evento especifico. Retorna `publication` e `publication_diagnostics`.

```http
GET /api/events
```

Use para listar eventos com filtros locais. Retorna diagnostico sem chamada Graph.

```http
GET /api/calendar-view
```

Use para grade de calendario baseada no read model local. Nao executa sync nem reidratacao automaticamente.

```http
GET /api/sync-status
```

Use para diagnostico por conta/job. Esse endpoint mostra saude da sincronizacao por conta, nao o estado de publicacao de um evento especifico.

## Comandos uteis

Logs do worker:

```powershell
docker compose logs worker
```

Logs do scheduler:

```powershell
docker compose logs scheduler
```

Rodar incremental para todas as contas habilitadas:

```powershell
docker compose exec app php artisan sync:incremental-all
```

Reidratar eventos incompletos em modo seguro:

```powershell
docker compose exec app php artisan graph:rehydrate-incomplete-events --owner-email=owner@example.test --from=2026-04-28 --to=2026-04-29 --dry-run
```

Aplicar reidratacao:

```powershell
docker compose exec app php artisan graph:rehydrate-incomplete-events --owner-email=owner@example.test --from=2026-04-28 --to=2026-04-29 --apply
```

Sincronizar snapshot organizacional:

```powershell
docker compose exec app php artisan graph:sync-organization-groups
```

## Cuidados operacionais

- Leituras de evento nao chamam Microsoft Graph.
- O diagnostico e derivado do banco local; se o worker ou scheduler estiver parado, ele pode ficar defasado.
- Jobs antigos sem `payload.event_id` ou `payload.calendar_event_id` podem nao ser correlacionados ao evento.
- Mensagens de erro sao sanitizadas e nao devem expor tokens, secrets, headers sensiveis ou payload bruto Graph.
- `event_links.provider_event_id` e o ID oficial do Microsoft Graph.
- `external_reference` nao deve ser usado como ID oficial do Graph para eventos Calendar Global vinculados.
- `GET /api/calendar-view` nao faz sync por range automaticamente. Use o endpoint administrativo de range sync antes da leitura quando precisar atualizar um intervalo.
