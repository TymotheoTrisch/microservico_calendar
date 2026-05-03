# Guia De Testes Manuais Do `calendar_global`

## Objetivo

Este guia descreve como validar manualmente a cobertura completa de eventos do Graph para `calendar_global` usando Swagger, PowerShell/curl e as rotas canonicas do microservico. O foco aqui e reproduzir os cenarios que o time consumidor precisa usar no dia a dia, com validacao objetiva do que ficou persistido localmente e do que foi enviado ao Graph.

## Pre requisitos

- ambiente Docker local em execucao com `docker-compose.calendar-global.prod.yml`
- `app`, `worker`, `scheduler`, `postgres` e `redis` ativos
- token interno do consumidor `calendar_global`
- assinatura configurada para `calendar_global`
- pelo menos uma `calendar_account` valida vinculada a um mailbox real ou ambiente de homologacao equivalente

Cabecalhos padrao para os exemplos:

```text
Authorization: Bearer change-me-calendar-global-access-token
X-Source-System: calendar_global
X-Request-Signature: change-me-calendar-global-signing-secret
Content-Type: application/json
Accept: application/json
```

## 1. Validacao via Swagger

O Swagger local fica em `http://localhost:48180/swagger` e a spec empacotada fica em `http://localhost:48180/swagger/openapi.yaml`. Antes de iniciar, faca `Ctrl+F5` para garantir que a spec carregada seja a mais recente.

Use o fluxo abaixo:

1. Clique em `Authorize` e informe o Bearer token do consumidor.
2. Abra a rota desejada.
3. Preencha `X-Source-System` com `calendar_global`.
4. Preencha `X-Request-Signature` com o secret correspondente.
5. Escolha um dos exemplos nomeados da spec ou cole o payload manualmente.

## 2. Criar evento enriquecido

Exemplo de `POST /api/events`:

```json
{
  "owner_email": "employee@example.com",
"event_type": "personal_event",
  "title": "Reuniao de operacao global",
  "description": "<p>Descricao rica enviada pelo calendario global.</p>",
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
    "display_name": "Sala principal",
    "address": {
      "street": "Rua Alpha, 100",
      "city": "Sao Paulo",
      "state": "SP",
      "postal_code": "01000-000",
      "country_or_region": "Brazil"
    }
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
    },
    {
      "email": "guest.two@example.com",
      "name": "Guest Two",
      "type": "optional"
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
  "external_reference": "calendar-global-manual-create-1",
  "idempotency_key": "calendar-global-manual-create-1",
  "metadata": {
    "source": "manual-test"
  }
}
```

O que validar:

- resposta `200` com `event_type=personal_event` e `source_system=calendar_global`
- `publication` pode vir `null` imediatamente, porque a publicacao e assincrona
- `GET /api/events/{eventId}` deve refletir o evento criado
- `GET /api/sync-status` deve mostrar o job correspondente ou, se necessario, permitir diagnostico de falha

## 3. Atualizar evento

Exemplo de `PATCH /api/events/{eventId}`:

```json
{
  "title": "Reuniao de operacao global atualizada",
  "starts_at": "2026-04-10T10:00:00-03:00",
  "ends_at": "2026-04-10T11:00:00-03:00",
  "timezone": "America/Sao_Paulo",
  "location": {
    "display_name": "Sala executiva"
  },
  "locations": [
    {
      "display_name": "Sala executiva"
    }
  ],
  "attendees": [
    {
      "email": "guest.one@example.com",
      "name": "Guest One",
      "type": "required"
    }
  ]
}
```

O que validar:

- `GET /api/events/{eventId}` deve mostrar o novo horario e o novo local
- se `attendees` vier vazio, a lista deve ser limpa
- se `location` vier `null`, o local principal deve ser removido

## 4. Excluir evento

Exemplo de `DELETE /api/events/{eventId}`:

```powershell
curl -X DELETE ^
  "http://localhost:48180/api/events/<event-id>" ^
  -H "Authorization: Bearer change-me-calendar-global-access-token" ^
  -H "X-Source-System: calendar_global" ^
  -H "X-Request-Signature: change-me-calendar-global-signing-secret" ^
  -H "Accept: application/json"
```

Para reuniao organizada com participantes, o DELETE sem confirmacao deve retornar validacao
orientando `/cancel` ou `force_delete=true`. Para validar exclusao direta confirmada:

```powershell
curl -X DELETE ^
  "http://localhost:48180/api/events/<event-id>?force_delete=true" ^
  -H "Authorization: Bearer change-me-calendar-global-access-token" ^
  -H "X-Source-System: calendar_global" ^
  -H "X-Request-Signature: change-me-calendar-global-signing-secret" ^
  -H "Accept: application/json"
```

O que validar:

- a resposta deve indicar sucesso
- `GET /api/events` nao deve listar o evento ativo
- `GET /api/sync-status` pode mostrar o job de delete ate sua conclusao

## 5. RSVP

### Accept

```json
{
  "action": "accept",
  "comment": "Confirmado.",
  "send_response": true
}
```

### Tentative com proposta de novo horario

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

### Erro esperado

Se `action=accept` vier com `proposed_new_time`, a API deve retornar `422 VALIDATION_FAILED`.

O que validar apos sucesso:

- `GET /api/events/{eventId}` deve refletir `response_status`
- `GET /api/sync-status` deve mostrar o job `graph_calendar_global_respond` concluido ou falho com erro rastreavel

## 6. Cancelamento

Exemplo de `POST /api/events/{eventId}/cancel`:

```json
{
  "comment": "Cancelado por indisponibilidade do organizador."
}
```

O que validar:

- `GET /api/events/{eventId}` deve refletir `status=cancelled` apos o job concluir
- `GET /api/sync-status` deve permitir diagnostico se houver falha de provider

## 7. Forward

Exemplo de `POST /api/events/{eventId}/forward`:

```json
{
  "comment": "Encaminhando para o novo grupo.",
  "recipients": [
    {
      "email": "novo.participante@example.com",
      "name": "Novo Participante"
    }
  ]
}
```

O que validar:

- a rota aceita a operacao e cria job assincrono
- o evento nao deve ser cancelado por esse fluxo
- `GET /api/sync-status` deve mostrar `graph_calendar_global_forward`

## 8. Consultar detalhe e listagem

### Detalhe

```powershell
curl "http://localhost:48180/api/events/<event-id>" ^
  -H "Authorization: Bearer change-me-calendar-global-access-token" ^
  -H "X-Source-System: calendar_global" ^
  -H "X-Request-Signature: change-me-calendar-global-signing-secret" ^
  -H "Accept: application/json"
```

### Listagem

```powershell
curl "http://localhost:48180/api/events?owner_email=employee@example.com" ^
  -H "Authorization: Bearer change-me-calendar-global-access-token" ^
  -H "X-Source-System: calendar_global" ^
  -H "X-Request-Signature: change-me-calendar-global-signing-secret" ^
  -H "Accept: application/json"
```

O que validar no retorno:

- `publication`
- `response_status`
- `organizer`
- `is_organizer`
- `location` e `locations`
- `attendees`
- `online_meeting`
- `recurrence`

## 9. Como validar sucesso assincrono

Quando a rota de escrita retorna antes do Graph terminar, valide assim:

1. Consulte `GET /api/events/{eventId}`.
2. Consulte `GET /api/sync-status`.
3. Verifique se `publication` foi preenchido ou atualizado.
4. Em falha permanente, verifique o `error_code` e `error_message` retornados em `sync-status`.

## 10. Comandos para testes automatizados finais

No checkout atual nao existe diretorio `tests/` versionado. Por isso, a validacao final deste pacote fica restrita aos testes manuais acima e aos smoke checks de health, Swagger e chamadas autenticadas da API.

## Documentos relacionados

- `docs/deploy/integrations/calendar-global-events.md`
- `docs/deploy/api-guide.md`
- `docs/deploy/consumer-calendar-global.md`
- `docs/deploy/authentication.md`
