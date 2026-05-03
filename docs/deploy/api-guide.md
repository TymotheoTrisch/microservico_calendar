# Guia Completo Da API

## Objetivo

Este guia consolida a parte da API mais usada pelos consumidores internos para a cobertura completa de eventos do Graph no fluxo `calendar_global`. Ele complementa a OpenAPI com contexto operacional, comportamento assincrono e persistencia local.

## Visao geral da cobertura atual

O microservico nao expoe o contrato bruto do Microsoft Graph. Todas as rotas usam um modelo canonico interno e publicam para o Graph por jobs assincronos quando o evento pertence ao consumidor `calendar_global`.

Esta entrega cobre:

- criacao, atualizacao, exclusao e leitura de eventos `source_system=calendar_global`
- leitura detalhada por `GET /api/events/{eventId}`
- RSVP por `respond`
- cancelamento por `cancel`
- encaminhamento por `forward`
- convidados, local principal, lista de locais, reuniao online e recorrencia da serie mestre
- preservacao desses campos no sync incremental vindo do Graph

Fora do escopo desta fase:

- anexos
- rotas dedicadas de ocorrencias e instancias de recorrencia
- webhooks/subscriptions

## Matriz rapida de rotas

| Rota | Metodo | Scope | Consumidor principal |
| --- | --- | --- | --- |
| `/api/events` | `POST` | `events.write` | `calendar_global`, `home_office` |
| `/api/events/{eventId}` | `PATCH` | `events.write` | `calendar_global`, `home_office` |
| `/api/events/{eventId}` | `DELETE` | `events.write` | `calendar_global`, `home_office` |
| `/api/events` | `GET` | `events.read` | `calendar_global`, `home_office` |
| `/api/events/{eventId}` | `GET` | `events.read` | `calendar_global`, `home_office` |
| `/api/events/{eventId}/telemetry` | `GET` | `sync.read` | `calendar_global` |
| `/api/events/{eventId}/respond` | `POST` | `events.respond` | `calendar_global` |
| `/api/events/{eventId}/cancel` | `POST` | `events.cancel` | `calendar_global` |
| `/api/events/{eventId}/forward` | `POST` | `events.forward` | `calendar_global` |
| `/api/calendar-view` | `GET` | `events.read` | `calendar_global`, `home_office` |
| `/api/sync-status` | `GET` | `sync.read` | `calendar_global`, `home_office` |
| `/api/sync/accounts/{calendarAccountId}/full` | `POST` | `sync.admin` | `calendar_global` |
| `/api/sync/accounts/{calendarAccountId}/incremental` | `POST` | `sync.admin` | `calendar_global` |
| `/api/sync/accounts/{calendarAccountId}/recover` | `POST` | `sync.admin` | `calendar_global` |

## Contrato enriquecido de eventos

Campos enriquecidos relevantes para o fluxo do Graph:

- `description_format`: `text` ou `html`
- `response_requested`: controla RSVP esperado
- `allow_new_time_proposals`: permite sugestao de novo horario
- `hide_attendees`: oculta lista de participantes
- `importance`: `low`, `normal`, `high`
- `sensitivity`: `normal`, `personal`, `private`, `confidential`
- `show_as`: `free`, `tentative`, `busy`, `oof`, `working_elsewhere`, `unknown`
- `location`: local principal
- `locations`: colecao completa de locais
- `attendees`: convidados
- `is_online_meeting`: indica reuniao online
- `online_meeting_provider`: provedor de reuniao
- `online_meeting`: dados retornados pelo Graph, como `join_url`
- `recurrence`: serie mestre recorrente
- `response_status`: estado de RSVP do mailbox vinculado
- `organizer`: organizador canonico
- `is_organizer`: se a conta vinculada e a organizadora
- `publication`: vinculo com o Graph baseado em `event_links`

`publication` usa o formato:

```json
{
  "provider": "microsoft_graph",
  "provider_event_id": "AAMkAG...",
  "status": "linked",
  "last_synced_at": "2026-04-07T10:30:00-03:00"
}
```

## Escrita canonica de eventos

### `POST /api/events`

Use para criar evento do Calendar Global com publicacao assincrona no Graph.

Exemplo:

```json
{
  "owner_email": "employee@example.com",
"event_type": "personal_event",
  "title": "Reuniao global semanal",
  "description": "<p>Pauta semanal.</p>",
  "description_format": "html",
  "starts_at": "2026-04-10T09:00:00-03:00",
  "ends_at": "2026-04-10T10:00:00-03:00",
  "timezone": "America/Sao_Paulo",
  "is_all_day": false,
  "response_requested": true,
  "allow_new_time_proposals": true,
  "hide_attendees": false,
  "importance": "high",
  "sensitivity": "normal",
  "show_as": "busy",
  "location": {
    "display_name": "Sala principal"
  },
  "locations": [
    {
      "display_name": "Sala principal"
    },
    {
      "display_name": "Sala backup"
    }
  ],
  "attendees": [
    {
      "email": "guest.one@example.com",
      "name": "Guest One",
      "type": "required"
    }
  ],
  "is_online_meeting": true,
  "online_meeting_provider": "teams_for_business",
  "recurrence": {
    "pattern": {
      "type": "weekly",
      "interval": 1,
      "days_of_week": ["friday"]
    },
    "range": {
      "type": "end_date",
      "start_date": "2026-04-10",
      "end_date": "2026-05-29",
      "recurrence_time_zone": "America/Sao_Paulo"
    }
  },
  "external_reference": "calendar-global-create-1",
  "idempotency_key": "calendar-global-create-1",
  "metadata": {
    "source": "manual-test"
  }
}
```

Comportamento interno:

- valida payload e escopo
- resolve a `calendar_account`
- persiste evento canonico
- agenda job de criacao no Graph
- retorna o recurso local imediatamente

### `PATCH /api/events/{eventId}`

Use para alterar campos canonicos de um evento ja existente. Campos omitidos permanecem inalterados. `attendees: []` remove convidados. `locations: []` limpa a lista de locais. `location: null` remove o local principal.

### `DELETE /api/events/{eventId}`

Use para solicitar a exclusao do evento. Para eventos sem publicacao Graph ativa, a remocao local pode ser aplicada imediatamente conforme as regras de seguranca do evento.

Para `source_system=calendar_global` com `event_link` Microsoft Graph ativo, o DELETE nao remove imediatamente o evento da listagem canonica ativa. A API agenda um job `graph_calendar_global_delete` e o evento continua consultavel com `publication_diagnostics.operation_state=pending` enquanto o worker ainda nao confirmou a exclusao no Graph. Se a chamada ao Graph falhar, o evento permanece consultavel e `publication_diagnostics.operation_state` passa a indicar `failed` ou `retrying`, conforme a falha registrada. So depois de sucesso no Graph o worker faz o soft delete local, marca o read model como deletado e atualiza o `event_link` para `deleted`.

Para `source_system=calendar_global`, eventos organizados pela conta dona e com participantes
exigem confirmacao explicita: `DELETE /api/events/{eventId}?force_delete=true`.
Sem essa confirmacao, use `POST /api/events/{eventId}/cancel` quando a intencao for
cancelamento Outlook com notificacao aos participantes.

## Leitura canonica

### `GET /api/events`

Usada para listagem operacional local. A rota nao consulta o Graph online. Ela le o modelo local e pode retornar `publication` quando existir `event_link`.

Quando `owner_email` e informado, a rota filtra somente uma `calendar_account` ja existente. Se a conta nao existir, retorna lista vazia; GET nao cria `calendar_account`, nao resolve grupos Entra ID e nao chama Microsoft Graph.

### `GET /api/events/{eventId}`

Usada para detalhe completo do evento. Retorna `publication`, `response_status`, `organizer`, `location`, `locations`, `attendees`, `online_meeting` e `recurrence`.

### `GET /api/events/{eventId}/telemetry`

Endpoint operacional para painel administrativo, suporte e observabilidade de eventos `source_system=calendar_global`.

Scope: `sync.read`

Regras:

- somente consumidor `calendar_global`;
- leitura 100% local;
- nao chama Microsoft Graph nem Entra ID;
- nao cria `calendar_account`;
- retorna 404 para evento inexistente, inacessivel ou de outro `source_system`;
- funciona para evento soft-deletado quando ainda existe no banco;
- sanitiza mensagens de erro, payloads e metadados para nao expor bearer token, assinatura, secrets ou headers sensiveis.

Parametros opcionais:

- `limit`: padrao `20`, maximo `100`;
- `include_payload`: padrao `false`; quando `true`, ainda retorna payload sanitizado;
- `include_audit`: padrao `true`;
- `include_errors`: padrao `true`.

Blocos retornados:

- `event`: dados base do evento;
- `publication`: resumo atual de publicacao;
- `publication_diagnostics`: diagnostico local atual;
- `event_link`: vinculo Microsoft Graph, quando existir;
- `sync_jobs`: ultimos jobs Graph correlacionados por `payload.event_id` ou `payload.calendar_event_id`;
- `integration_errors`: ultimos erros persistidos para o evento;
- `audit_logs`: ultimos logs de auditoria do evento;
- `timeline`: linha do tempo consolidada em ordem decrescente;
- `summary`: estado atual, flags de pendencia/falha e `recommended_action`.

Exemplo resumido:

```json
{
  "success": true,
  "data": {
    "event": {
      "id": "22222222-2222-4222-8222-222222222222",
      "source_system": "calendar_global",
      "event_type": "personal_event",
      "status": "active",
      "owner_email": "calendar.owner@example.test",
      "calendar_account_id": "11111111-1111-4111-8111-111111111111",
      "title": "Reuniao global",
      "starts_at": "2026-04-08T10:00:00-03:00",
      "ends_at": "2026-04-08T11:00:00-03:00",
      "timezone": "America/Sao_Paulo",
      "deleted_at": null
    },
    "summary": {
      "current_state": "pending",
      "has_active_graph_link": true,
      "has_pending_operation": true,
      "has_failed_operation": false,
      "last_success_at": "2026-04-08T09:55:00-03:00",
      "last_failure_at": null,
      "recommended_action": "wait_for_worker"
    }
  }
}
```

### `GET /api/calendar-view`

Usada para leitura consolidada por faixa de data e filtros organizacionais. Ela continua sendo leitura local, sem round trip online ao Graph para montar a resposta.

Para Calendar Global, `team_code` e `sector_code` sao snapshots locais resolvidos a partir dos grupos Entra ID do usuario durante bootstrap e sync full/incremental/range. Eles nao sao consultados online no Graph durante a leitura. `team_code` e `sector_code` guardam IDs estaveis dos grupos; `team_name` e `sector_name` guardam os `displayName` correspondentes.

Quando `owner_email` e informado, a rota filtra somente uma `calendar_account` ja existente. Se a conta nao existir, retorna lista vazia; GET nao cria `calendar_account`, nao resolve grupos Entra ID e nao chama Microsoft Graph.

## Novas rotas de acao sobre eventos do Graph

### `POST /api/events/{eventId}/respond`

Objetivo: responder convite como a propria conta vinculada ao evento.

Scope: `events.respond`

Body:

```json
{
  "action": "tentative",
  "comment": "Posso participar com ajuste.",
  "send_response": true,
  "proposed_new_time": {
    "starts_at": "2026-04-10T11:00:00-03:00",
    "ends_at": "2026-04-10T12:00:00-03:00",
    "timezone": "America/Sao_Paulo"
  }
}
```

Regras:

- `accept`, `decline` e `tentative` sao suportados
- `proposed_new_time` so e valido para `decline` e `tentative`
- a rota cria `sync_job` pendente e auditoria de requisicao
- o worker chama o provider do Graph e atualiza `response_status`

### `POST /api/events/{eventId}/cancel`

Objetivo: cancelar a reuniao no Graph a partir do contexto do organizador.

Scope: `events.cancel`

Body:

```json
{
  "comment": "Cancelado por ajuste de planejamento."
}
```

Comportamento:

- cria `sync_job` pendente
- registra auditoria
- o worker chama o Graph
- o evento local passa a `status=cancelled`

### `POST /api/events/{eventId}/forward`

Objetivo: encaminhar um convite existente pelo Microsoft Graph/Outlook para novos destinatarios. Esta rota nao adiciona participantes ao evento canonico, nao altera `attendees` e nao reprojeta o read model como mudanca de participantes. Para adicionar ou remover participantes do evento local e sincronizar essa mudanca com o Graph, use `PATCH /api/events/{eventId}` atualizando `attendees`.

Scope: `events.forward`

Body:

```json
{
  "comment": "Encaminhando convite pelo Outlook.",
  "recipients": [
    {
      "email": "destinatario.encaminhado@example.com",
      "name": "Destinatario Encaminhado"
    }
  ]
}
```

Comportamento:

- cria `sync_job` pendente
- registra auditoria
- o worker chama o Graph
- o evento permanece ativo
- `attendees` permanece inalterado em `calendar_events` e `calendar_event_read_models`

## Comportamento assincrono e persistencia

Toda escrita voltada ao Graph segue o mesmo fluxo:

1. request HTTP validado
2. handler/service de application
3. persistencia local do evento ou da solicitacao
4. criacao de `sync_job`
5. job assincrono
6. chamada ao Graph
7. persistencia em `event_links`, `audit_logs` e, em falha permanente, `integration_errors`
8. atualizacao do `calendar_event_read_models`, quando a operacao altera estado local projetavel

Persistencia esperada por tipo de operacao:

- create/update/delete: `calendar_events`, `calendar_event_read_models`, `event_links`, `sync_jobs`, `audit_logs`
- respond: `sync_jobs`, `audit_logs`, `event_links`, `response_status` no evento e no read model
- cancel: `sync_jobs`, `audit_logs`, `event_links`, `status=cancelled`
- forward: `sync_jobs`, `audit_logs`, `event_links`

## Seguranca e erros

Cabecalho obrigatorio:

```text
Authorization: Bearer <jwt-emitido-pelo-microsoft-entra-id>
```

`X-Source-System` pode ser enviado como contexto auxiliar, mas a identidade do consumidor vem do JWT Entra e do mapeamento `entra_app_id`. Em runtime, o mapeamento e as politicas sao lidos primeiro das tabelas `api_consumers`, `api_consumer_scopes`, `api_consumer_operations` e `api_consumer_grants`; `INTERNAL_AUTH_CONSUMERS_JSON` fica como bootstrap/fallback.

As listagens tambem aplicam autorizacao por recurso. Em `GET /api/events`, `GET /api/calendar-view` e `GET /api/sync-status`, o backend intersecta os filtros do caller com `allowed_owner_emails`, `allowed_team_codes`, `allowed_sector_codes` e `allowed_event_sources` do consumer autenticado. Se `allow_all_accounts=false` e nenhum grant bater, o retorno e vazio.

Erros comuns:

- `401 INTERNAL_AUTHENTICATION_REQUIRED`
- `401 ENTRA_JWT_INVALID_SIGNATURE`
- `401 ENTRA_JWT_CONSUMER_NOT_MAPPED`
- `403 INTERNAL_AUTHORIZATION_SCOPE_REQUIRED`
- `404 CALENDAR_EVENT_NOT_FOUND`
- `422 VALIDATION_FAILED`
- `422 GRAPH_EVENT_LINK_NOT_FOUND`

## Matriz final de cobertura

| Capacidade | Estado |
| --- | --- |
| CRUD enriquecido | Coberto |
| `GET /api/events/{eventId}` | Coberto |
| RSVP | Coberto |
| Cancelamento | Coberto |
| Forward | Coberto |
| `location` e `locations` | Coberto |
| `online_meeting` | Coberto |
| Serie mestre recorrente | Coberto |
| Ocorrencias detalhadas | Parcialmente coberto |
| Anexos | Fora do escopo |
| Webhooks/subscriptions | Fora do escopo |

## Documentos relacionados

- `docs/deploy/integrations/calendar-global-events.md`
- `docs/deploy/consumer-calendar-global.md`
- `docs/deploy/authentication.md`
- `docs/deploy/local-development.md`
- `docs/deploy/testing/calendar-global-manual-testing.md`
- `docs/deploy/openapi.yaml`
