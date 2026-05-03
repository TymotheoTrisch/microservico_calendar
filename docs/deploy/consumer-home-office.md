# Integracao Com O Sistema De Home Office

## Papel do consumidor

O `home_office` usa este microservico no modo transacional.

Responsabilidades principais:

- identificar o colaborador por `owner_email`
- criar eventos `home_office`
- atualizar eventos existentes quando a escala mudar
- remover eventos cancelados
- consultar leitura local quando precisar confirmar o estado persistido

O `home_office` nao deve administrar sync de Graph por endpoints operacionais.

## Token e scopes

Consumidor esperado:

- `home_office`

Scopes minimos:

- `events.read`
- `events.write`

## Fluxo real recomendado

### Criacao

1. O sistema identifica o colaborador por `owner_email`.
2. Chama `POST /api/events`.
3. O microservico faz bootstrap da conta se necessario.
4. O evento e persistido localmente.
5. O read model e atualizado.
6. Um job de publicacao no Graph e enfileirado.

## Categorias controladas no calendario

O microservico publica e reconhece categorias especificas no Microsoft Graph:

- `Home Office`: categoria obrigatoria para eventos de home office
- `Holiday`: categoria usada para feriados publicados pelo servico
- `No Home Office / Leave`: categoria usada para bloqueios como ausencia, atestado, ferias ou dia sem home office

Regra importante para o fluxo de home office:

- ao ler eventos vindos do calendario, o servico so classifica um item como `home_office` se a categoria `Home Office` estiver presente
- descobrir um evento com titulo parecido nao basta para o sistema de home office considera-lo como home office
- se a categoria `Home Office` nao existir no calendario do colaborador, o microservico a cria antes de publicar o evento

### Atualizacao

1. O sistema localiza o `eventId` interno do evento.
2. Chama `PATCH /api/events/{eventId}` com os campos alterados.
3. O microservico atualiza a base local e agenda o update externo.

### Remocao

1. O sistema localiza o `eventId` interno.
2. Chama `DELETE /api/events/{eventId}`.
3. O microservico aplica soft delete local e agenda a remocao externa.

## Bootstrap por email

O Home Office nao precisa cadastrar `calendar_accounts` manualmente.

Se `owner_email` ainda nao existir:

- o microservico cria a conta local
- tenta enriquecer a conta com snapshot organizacional
- persiste `organization_resolution_status`

## Contexto organizacional

Quando o Home Office ja conhece dados confiaveis do colaborador, pode enviar `organization` no write path.

Exemplo:

```json
{
  "owner_email": "employee@example.com",
  "event_type": "home_office",
  "title": "Home office day",
  "starts_at": "2026-04-01T09:00:00+00:00",
  "ends_at": "2026-04-01T18:00:00+00:00",
  "timezone": "UTC",
  "is_all_day": false,
  "organization": {
    "team_code": "TEAM-A",
    "team_name": "Team Alpha",
    "sector_code": "OPS",
    "sector_name": "Operations",
    "leader_email": "leader@example.com",
    "external_identifiers": {
      "employee_id": "EMP-001"
    }
  }
}
```

Regra importante:

- o `home_office` vem com `capabilities.organization_override=true` por padrao
- consumidores sem essa capability recebem `422 VALIDATION_FAILED` ao enviar `organization`

## Idempotencia

Se o sistema de origem puder reenviar a mesma operacao, use `idempotency_key`.

Exemplo de chave:

```text
home-office-employee@example.com-2026-04-01
```

Beneficio:

- evita duplicidade se o mesmo POST for reenviado

## Quando usar cada rota

### `POST /api/events`

Use quando o evento ainda nao existe no microservico.

### `PATCH /api/events/{eventId}`

Use quando o evento ja existe e voce quer manter o mesmo registro interno.

### `DELETE /api/events/{eventId}`

Use quando o evento nao deve mais existir.

### `GET /api/events`

Use para validar o detalhe canonico persistido.

### `GET /api/calendar-view`

Use para consultar a agenda de um colaborador dentro de uma janela.

## Exemplo real com `curl`

```bash
curl -X POST \
  -H "Authorization: Bearer <JWT_ENTRA_HOME_OFFICE>" \
  -H "X-Source-System: home_office" \  -H "Content-Type: application/json" \
  -d '{
    "owner_email": "employee@example.com",
    "event_type": "home_office",
    "title": "Home office day",
    "description": "Wednesday remote work",
    "starts_at": "2026-04-01T09:00:00+00:00",
    "ends_at": "2026-04-01T18:00:00+00:00",
    "timezone": "UTC",
    "is_all_day": false,
    "idempotency_key": "home-office-employee@example.com-2026-04-01"
  }' \
  http://localhost:8080/api/events
```

## O que o Home Office nao deve fazer

- nao chamar `/api/sync-status`
- nao chamar endpoints `/api/sync/...`
- nao usar token de `calendar_global`
- nao depender de leitura do Graph em tempo real
- nao usar `calendar_account_id` como identificador funcional principal

## Guia rapido de troubleshooting

### `422` pedindo conta para `home_office`

Verifique se pelo menos um destes campos foi enviado:

- `owner_email`
- `calendar_account_id`

### `403` ao enviar `organization`

Verifique se a chamada esta autenticada como `home_office`.

### Evento criado, mas nao aparece no Outlook

Confirme:

- o job de publicacao foi criado
- a fila `sync` ou `default` esta sendo consumida
- nao houve falha de integracao com Graph
- a categoria `Home Office` existe no calendario e foi aplicada ao evento

Para diagnostico operacional, o suporte deve usar `calendar_global` e `GET /api/sync-status`.
