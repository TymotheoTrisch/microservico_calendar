# Cobertura Completa De Eventos Do Graph Para `calendar_global`

## Objetivo

Este documento consolida a cobertura atual do recurso `event` do Microsoft Graph para o consumidor `calendar_global`. Ele descreve o contrato canonico do microservico, o comportamento assincrono, a persistencia local e os limites conhecidos do escopo atual.

Use este documento como referencia principal quando o time do calendario global precisar integrar criacao, atualizacao, exclusao, RSVP, cancelamento, encaminhamento e leitura de detalhes de eventos sincronizados com o Microsoft Graph.

## 1. Visao geral da cobertura atual

Antes desta entrega, o microservico ja cobria criacao, atualizacao, exclusao e leitura canonica de eventos, com sincronizacao incremental vinda do Graph e publicacao assincrona para alguns tipos internos. Nesta fase, a cobertura do consumidor `calendar_global` foi ampliada para tratar o recurso `event` do Graph de forma muito mais proxima do uso operacional do calendario global.

Hoje o microservico cobre:

- CRUD enriquecido de eventos com `source_system=calendar_global`
- leitura de detalhe via `GET /api/events/{eventId}`
- RSVP via `accept`, `decline` e `tentative`
- cancelamento do evento pelo organizador
- encaminhamento para novos destinatarios
- convidados, local principal e lista de locais
- reuniao online e metadados de `online_meeting`
- recorrencia da serie mestre
- preservacao desses campos no sync incremental do Graph para o modelo canonico local

Esta fase nao cobre:

- anexos de evento
- ocorrencias e instancias expandidas de recorrencia por rota dedicada
- webhooks/subscriptions
- upload grande de anexos
- operacoes de mailbox fora do dominio de eventos do calendario

## 2. Contrato enriquecido de eventos

O recurso canonico exposto por `POST /api/events`, `PATCH /api/events`, `GET /api/events`, `GET /api/events/{eventId}` e `GET /api/calendar-view` inclui campos internos e campos enriquecidos herdados do Graph.

### Campos principais do contrato enriquecido

- `description_format`
  Define o formato do campo `description`. Os valores aceitos sao `text` e `html`. Quando o Graph devolve corpo HTML, o microservico preserva essa informacao no modelo canonico.
- `response_requested`
  Informa se o organizador espera resposta formal dos participantes. Isso afeta o comportamento de RSVP no Graph.
- `allow_new_time_proposals`
  Controla se os convidados podem sugerir novo horario no Graph. O campo tambem orienta o uso de `proposed_new_time` na rota de RSVP.
- `hide_attendees`
  Indica se a lista de participantes deve ficar oculta para os convidados.
- `importance`
  Espelha a importancia do evento no Graph. Valores suportados: `low`, `normal`, `high`.
- `sensitivity`
  Representa a classificacao de sensibilidade do evento. Valores suportados: `normal`, `personal`, `private`, `confidential`.
- `show_as`
  Controla a disponibilidade esperada no calendario. Valores suportados: `free`, `tentative`, `busy`, `oof`, `working_elsewhere`, `unknown`.
- `location`
  Local principal do evento. Quando `locations` estiver presente, o primeiro item da colecao deve espelhar `location`.
- `locations`
  Colecao opcional de locais. Use quando houver multiplos locais ou quando o Graph devolver uma lista mais rica do que um unico local principal.
- `is_online_meeting`
  Indica se o evento foi configurado como reuniao online.
- `online_meeting_provider`
  Identifica o provedor da reuniao online. O contrato atual aceita `teams_for_business`, `skype_for_business`, `skype_for_consumer` e `unknown`.
- `online_meeting`
  Bloco somente leitura com os dados retornados pelo Graph, como `join_url` quando disponivel.
- `recurrence`
  Representa a serie mestre recorrente. O contrato atual cobre a serie principal, nao as ocorrencias individuais por rota dedicada.
- `response_status`
  Estado atual de resposta do participante no mailbox vinculado. Exemplo: `accepted`, `declined`, `tentativelyAccepted`.
- `organizer`
  Dados canonicos do organizador retornados pelo Graph.
- `is_organizer`
  Indica se a conta vinculada ao evento e efetivamente a organizadora.
- `publication`
  Resume o vinculo com o Graph usando dados de `event_links`. O bloco inclui `provider`, `provider_event_id`, `status` e `last_synced_at`.

### Campos de suporte operacional

- `idempotency_key`
  Controla deduplicacao de `POST /api/events` por `source_system + idempotency_key`. Repetir a mesma chave nao faz patch; a API retorna o registro ja existente.
- `external_reference`
  Referencia de negocio do sistema consumidor. Use para correlacao com o identificador do sistema global.
- `metadata`
  Area livre para contexto adicional do consumidor. Nao substitui os campos canonicos enriquecidos.

## 3. Rotas novas e uso diario

### `GET /api/events/{eventId}`

Objetivo: consultar um unico evento canonico com os campos enriquecidos, incluindo `publication`, `response_status`, `organizer`, `online_meeting`, `location`, `locations`, `attendees` e `recurrence`.

Quando usar: ao abrir a tela de detalhe do evento, ao confirmar o estado apos um job assincrono ou ao depurar um vinculo com o Graph.

Quem usa: principalmente `calendar_global`, mas qualquer consumidor com `events.read` e rota permitida pelo controle interno pode usar a leitura canonica.

Escopo: `events.read`

Comportamento interno: nao chama o Graph online para montar a resposta. A rota le do modelo canonico e do read model local.

Persistencia envolvida: `calendar_events`, `calendar_event_read_models` e `event_links`.

Impacto no Graph: nenhum. A rota e somente leitura.

Erros esperados:

- `404 CALENDAR_EVENT_NOT_FOUND`
- erros de autenticacao ou escopo (`401` e `403`)

### `POST /api/events/{eventId}/respond`

Objetivo: responder a um convite existente no Graph como a propria conta vinculada ao evento.

Quando usar: quando o calendario global precisar aceitar, recusar ou marcar como tentativo um convite presente no mailbox do funcionario.

Quem usa: `calendar_global`

Escopo: `events.respond`

Body:

```json
{
  "action": "tentative",
  "comment": "Consigo participar com ajuste de horario.",
  "send_response": true,
  "proposed_new_time": {
    "starts_at": "2026-04-10T10:00:00-03:00",
    "ends_at": "2026-04-10T11:00:00-03:00",
    "timezone": "America/Sao_Paulo"
  }
}
```

Comportamento assincrono: a rota cria um `sync_job` pendente do tipo `graph_calendar_global_respond`, registra auditoria de requisicao pendente e devolve a aceitacao da operacao. O worker depois chama o provider do Graph e atualiza `response_status` no evento local.

Persistencia gerada:

- `sync_jobs`
- `audit_logs`
- `event_links` com `link_status=updated`
- `calendar_events` e `calendar_event_read_models` com `response_status` atualizado

Impacto no Graph: o provider chama a operacao de RSVP correspondente no evento vinculado.

Erros esperados:

- `422 VALIDATION_FAILED` quando `proposed_new_time` for usado com `action=accept`
- `422 GRAPH_EVENT_LINK_NOT_FOUND` se o evento ainda nao tiver vinculo com o Graph
- `404 CALENDAR_EVENT_NOT_FOUND`
- `403 INTERNAL_AUTHORIZATION_SCOPE_REQUIRED`

### `POST /api/events/{eventId}/cancel`

Objetivo: cancelar um evento no Graph a partir do mailbox que o organiza.

Quando usar: quando o organizador precisa cancelar uma reuniao criada pelo calendario global ou importada e reconhecida como pertencente a mesma conta.

Quem usa: `calendar_global`

Escopo: `events.cancel`

Body:

```json
{
  "comment": "Evento cancelado por replanejamento operacional."
}
```

Comportamento assincrono: a rota agenda `graph_calendar_global_cancel`, registra auditoria de requisicao pendente e devolve a operacao aceita. O job depois chama o Graph, marca o evento local como `cancelled` e grava metadado de cancelamento.

Persistencia gerada:

- `sync_jobs`
- `audit_logs`
- `event_links` com `link_status=updated`
- `calendar_events.status=cancelled`
- `calendar_event_read_models.status=cancelled`

Impacto no Graph: o evento vinculado e cancelado no mailbox correspondente.

Erros esperados:

- `403 INTERNAL_AUTHORIZATION_SCOPE_REQUIRED`
- `422 GRAPH_EVENT_LINK_NOT_FOUND`
- `404 CALENDAR_EVENT_NOT_FOUND`

### `POST /api/events/{eventId}/forward`

Objetivo: encaminhar um evento existente para novos destinatarios.

Quando usar: quando o calendario global precisa reenviar uma reuniao do Graph para outras pessoas sem alterar o status do evento original.

Quem usa: `calendar_global`

Escopo: `events.forward`

Body:

```json
{
  "comment": "Encaminhando para acompanhamento adicional.",
  "recipients": [
    {
      "email": "novo.participante@example.com",
      "name": "Novo Participante"
    }
  ]
}
```

Comportamento assincrono: a rota agenda `graph_calendar_global_forward`, registra auditoria de requisicao pendente e devolve a operacao aceita. O job chama o Graph, atualiza o `event_link` e conclui sem cancelar nem alterar indevidamente o status do evento.

Persistencia gerada:

- `sync_jobs`
- `audit_logs`
- `event_links` com `link_status=updated`

Impacto no Graph: o evento e encaminhado para os destinatarios informados.

Erros esperados:

- `403 INTERNAL_AUTHORIZATION_SCOPE_REQUIRED`
- `422 GRAPH_EVENT_LINK_NOT_FOUND`
- `404 CALENDAR_EVENT_NOT_FOUND`

## 4. RSVP, cancelamento e forward

`accept` confirma participacao. `decline` recusa o convite. `tentative` marca uma participacao provisoria. O microservico traduz essas acoes para o provider do Graph, atualiza o `response_status` local e persiste auditoria operacional.

`proposed_new_time` so deve ser usado com `decline` ou `tentative`. Quando enviado com `accept`, a validacao retorna `422`, porque a API nao aceita proposta de novo horario em uma confirmacao definitiva.

Cancelamento exige que o mailbox vinculado ao evento tenha permissao e papel compativel com o organizador efetivo. Na pratica, o fluxo atual foi desenhado para eventos cuja conta vinculada e quem organiza a reuniao. O cancelamento gera job assincrono, atualiza o status local para `cancelled` e mantem o historico operacional.

Forward nao substitui RSVP nem cancelamento. Ele apenas encaminha o evento a outros destinatarios e deixa o evento principal ativo. Para o `calendar_global`, isso e util quando a tela de operacao precisa reenviar uma reuniao sem recriar o evento.

## 5. Reuniao online, localizacoes e recorrencia

`is_online_meeting` e a intencao de que o evento use reuniao online. `online_meeting_provider` informa qual provedor foi solicitado. `online_meeting` e o retorno efetivo do Graph, incluindo `join_url` quando a plataforma gera o link.

`location` representa o local principal. `locations` representa a colecao completa de locais. O primeiro item de `locations` deve espelhar `location`, e o microservico preserva esse comportamento na ida para o Graph e na leitura vinda do sync incremental.

A recorrencia coberta nesta fase e a da serie mestre. O microservico preserva `pattern` e `range` no campo `recurrence`, mas nao expande ocorrencias individuais por rota especifica. Se o consumidor precisar listar instancias de uma serie no futuro, isso entra como proxima fase, nao como comportamento implicito desta entrega.

## 6. Seguranca e autenticacao

As rotas desta cobertura usam autenticacao interna por Bearer token e `X-Request-Signature`, sempre associadas ao `X-Source-System`.

Scopes relevantes:

- `events.read`
- `events.write`
- `events.respond`
- `events.cancel`
- `events.forward`

Consumidor principal destas rotas: `calendar_global`.

Exemplo seguro de cabecalhos:

```text
Authorization: Bearer change-me-calendar-global-access-token
X-Source-System: calendar_global
X-Request-Signature: change-me-calendar-global-signing-secret
```

Nunca use token real em documento, commit ou screenshot. Para testes locais, sempre use placeholders equivalentes aos configurados em `.env` ou `INTERNAL_AUTH_CONSUMERS_JSON`.

## 7. Fluxo interno do microservico

O fluxo interno segue a mesma arquitetura em camadas para todas as operacoes novas:

1. O request HTTP entra pelo controller e pela request de validacao.
2. A camada de application monta o input e valida autorizacao por escopo.
3. Para operacoes que tocam o Graph, o service de request cria um `sync_job` pendente e registra auditoria de solicitacao.
4. O worker executa o job assincrono.
5. O service de operacao chama o provider do Graph encapsulado em `Integrations/MicrosoftGraph`.
6. O resultado e persistido em `event_links`, `calendar_events`, `calendar_event_read_models`, `audit_logs` e, quando houver falha permanente, em `integration_errors`.
7. O sync incremental continua alimentando o modelo local com as mudancas recebidas do Graph, inclusive os campos enriquecidos desta fase.

## 8. Guia pratico para integracao no `calendar_global`

Fluxo diario recomendado:

1. Criar evento com `POST /api/events` usando `X-Source-System=calendar_global` e campos genericos como `show_as`, `is_all_day` e `metadata.graph_publication_profile`.
2. Acompanhar a vinculacao com o Graph pelo bloco `publication` em `GET /api/events/{eventId}` ou `GET /api/events`.
3. Atualizar detalhes com `PATCH /api/events/{eventId}` quando houver mudanca de horario, participantes, local, reuniao online ou recorrencia.
4. Excluir com `DELETE /api/events/{eventId}` quando o evento deixar de existir internamente.
   Para reunioes organizadas pelo Calendar Global com participantes, use
   `DELETE /api/events/{eventId}?force_delete=true` somente quando a intencao for
   remocao direta; para cancelamento Outlook/notificacao, use `/cancel`.
5. Usar `POST /api/events/{eventId}/respond` para RSVP de convites recebidos.
6. Usar `POST /api/events/{eventId}/cancel` quando o organizador precisar cancelar a reuniao.
7. Usar `POST /api/events/{eventId}/forward` para encaminhar a reuniao a outros destinatarios.
8. Consultar `GET /api/events/{eventId}` quando a UI precisar de detalhe completo.
9. Consultar `GET /api/events` e `GET /api/calendar-view` para leitura local consolidada.

Interpretacao rapida de estados:

- `publication=null`: o evento ainda nao foi vinculado ao Graph ou nao deveria ser publicado
- `publication.status=linked`: existe vinculo ativo com o Graph
- `publication.status=updated`: houve operacao recente sobre o vinculo
- `status=cancelled`: o evento foi cancelado no fluxo canonico local
- `response_status.response`: estado atual de RSVP para a conta vinculada

## 9. Matriz final de cobertura

| Capacidade | Estado atual | Observacao |
| --- | --- | --- |
| CRUD enriquecido de eventos `source_system=calendar_global` | Coberto | Inclui campos avancados do Graph |
| `GET /api/events/{eventId}` | Coberto | Detalhe canonico com `publication` |
| RSVP (`accept`, `decline`, `tentative`) | Coberto | `proposed_new_time` so para `decline` e `tentative` |
| Cancelamento | Coberto | Fluxo assincrono e restrito ao contexto do organizador |
| Forward | Coberto | Encaminha sem cancelar o evento |
| `location` e `locations` | Coberto | Persistidos e preservados no sync incremental |
| `attendees` | Coberto | Persistidos localmente e publicados no Graph |
| `online_meeting` | Coberto | Inclui dados retornados pelo Graph |
| Serie mestre recorrente | Coberto | `recurrence` da serie principal |
| Ocorrencias e instancias de recorrencia | Parcialmente coberto | Lidas pelo Graph quando retornadas, mas sem rota dedicada de instancias |
| Anexos | Fora do escopo | Sem rotas de attachment nesta fase |
| Webhooks/subscriptions | Fora do escopo | Nao implementado nesta fase |

## Documentos relacionados

- `docs/guides/api.md`
- `docs/integrations/calendar-global.md`
- `docs/guides/authentication.md`
- `docs/operations/test-calendar-global.md`
- `docs/api/openapi.yaml`
