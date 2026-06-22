# API externa de integracao de calendario

Este guia documenta as rotas destinadas a sistemas externos para autenticar,
cadastrar Contas Outlook, consultar o calendario local, operar eventos e
controlar sincronizacoes.

As rotas `/api/admin/*` pertencem exclusivamente ao painel administrativo e nao
devem ser usadas por integracoes externas.

Base local de exemplo:

```text
http://wdsbrcbo-00104:48080
```

O contrato HTTP canonico e navegavel no Swagger da aplicacao e esta definido em
[`docs/api/openapi.yaml`](../api/openapi.yaml).

## Visao geral das rotas

| Metodo | Rota | Finalidade |
| --- | --- | --- |
| `GET` | `/api/health/live` | Verificar se o processo HTTP esta ativo |
| `GET` | `/api/health/ready` | Verificar dependencias necessarias para operar |
| `POST` | `/api/auth/token` | Emitir sessao operacional |
| `GET` | `/api/auth/me` | Consultar sessao atual |
| `POST` | `/api/auth/refresh` | Rotacionar token da sessao |
| `POST` | `/api/auth/logout` | Revogar sessao atual |
| `POST` | `/api/calendar-accounts` | Cadastrar Conta Outlook e iniciar full sync |
| `PATCH` | `/api/calendar-accounts/{id}` | Atualizar governanca da Conta Outlook |
| `GET` | `/api/events` | Listar eventos locais |
| `POST` | `/api/events` | Criar evento |
| `GET` | `/api/events/{eventId}` | Consultar evento |
| `PATCH` | `/api/events/{eventId}` | Atualizar evento |
| `DELETE` | `/api/events/{eventId}` | Excluir evento |
| `POST` | `/api/events/{eventId}/respond` | Responder convite |
| `POST` | `/api/events/{eventId}/cancel` | Cancelar reuniao como organizador |
| `POST` | `/api/events/{eventId}/forward` | Encaminhar evento |
| `GET` | `/api/events/{eventId}/telemetry` | Consultar diagnostico operacional |
| `GET` | `/api/calendar-view` | Consultar janela consolidada local |
| `GET` | `/api/sync-status` | Consultar status agregado de sync |
| `DELETE` | `/api/sync/accounts/{calendarAccountId}` | Arquivar Conta Outlook |
| `POST` | `/api/sync/accounts/{calendarAccountId}/full` | Solicitar full sync |
| `POST` | `/api/sync/accounts/{calendarAccountId}/incremental` | Solicitar incremental sync |
| `POST` | `/api/sync/accounts/{calendarAccountId}/range` | Solicitar sync por intervalo |
| `POST` | `/api/sync/accounts/{calendarAccountId}/recover` | Recuperar estado operacional de sync |
| `POST` | `/api/sync/jobs/{syncJobId}/reprocess` | Reprocessar sync job |

## Convencoes gerais

### Autenticacao e headers

As rotas protegidas usam token opaco local emitido por `POST /api/auth/token`.
Nao envie diretamente tokens Microsoft Entra ou Microsoft Graph.

```http
Authorization: Bearer <token-opaco-local>
X-Source-System: calendar_global
Accept: application/json
Content-Type: application/json
```

`Content-Type` e necessario somente quando houver body. O valor de
`X-Source-System` precisa ser o mesmo source_system cadastrado no consumer e
usado na emissao do token; divergencia retorna
`403 APP_AUTH_SOURCE_SYSTEM_MISMATCH`.

Cada rota protegida tambem valida o consumer, o scope, a operation e os grants
do ator. O `source_system` registra o contexto da chamada, mas nao concede
permissao sozinho.

### Identificadores

- `{eventId}` e o UUID canonico local do evento.
- `{syncJobId}` e o UUID local do job.
- `{calendarAccountId}` aceita UUID interno ou `owner_email` URL-encoded.
- `{id}` de `PATCH /api/calendar-accounts/{id}` tambem aceita
  `provider_calendar_id` e `provider_account_id`.
- Use `%40` no lugar de `@` em emails enviados no path.

### Datas e fusos

- Envie instantes em ISO 8601 com offset, por exemplo
  `2026-06-12T13:00:00-03:00`.
- Envie `timezone` como identificador IANA, por exemplo `America/Sao_Paulo`.
- Eventos retornam `starts_at` e `ends_at` formatados no fuso do evento.
- Datas operacionais, como `created_at`, podem ser retornadas em UTC.

### Envelope de sucesso

Salvo quando indicado em uma rota, respostas de sucesso seguem:

```json
{
  "success": true,
  "data": {}
}
```

### Envelope de erro

```json
{
  "success": false,
  "message": "Descricao segura do erro.",
  "error_code": "VALIDATION_FAILED",
  "request_id": "00000000-0000-4000-8000-000000000000",
  "details": {}
}
```

Erros comuns a todas as rotas protegidas:

| HTTP | `error_code` ou categoria | Significado |
| --- | --- | --- |
| `401` | `INTERNAL_AUTHENTICATION_REQUIRED` | Header bearer ausente ou malformado |
| `401` | `APP_SESSION_TOKEN_INVALID` | Token desconhecido |
| `401` | `APP_SESSION_REVOKED` | Sessao revogada |
| `401` | `APP_SESSION_EXPIRED` | TTL do token expirou |
| `401` | `APP_SESSION_ABSOLUTE_EXPIRED` | Limite absoluto da cadeia expirou |
| `403` | `APP_AUTH_SOURCE_SYSTEM_MISMATCH` | Header e sessao usam origens diferentes |
| `403` | `FORBIDDEN` | Scope, operation, perfil ou grant insuficiente |
| `422` | `VALIDATION_FAILED` | Body ou query invalida |
| `429` | rate limit | Limite interno excedido |

Nas rotas de busca `GET /api/events`, `GET /api/calendar-view` e
`GET /api/sync-status`, filtros informados precisam existir em uma
`calendar_account` ativa no banco local:

| HTTP | `error_code` | Significado |
| --- | --- | --- |
| `404` | `CALENDAR_ACCOUNT_NOT_FOUND` | `owner_email` ou `calendar_account_id` nao existe no banco |
| `404` | `TEAM_NOT_FOUND` | Nenhuma conta ativa possui o `team_code` informado |
| `404` | `SECTOR_NOT_FOUND` | Nenhuma conta ativa possui o `sector_code` informado |

O erro inclui `details.filter` e `details.value`. Essa validacao e somente
local: nao cria contas e nao consulta o Microsoft Graph. Quando todos os
filtros existem, mas nao ha eventos no periodo, a resposta continua sendo
sucesso com `items: []`.

Use sempre o `request_id` ao solicitar diagnostico. Nunca registre ou envie o
token completo em logs.

## Health checks

As rotas de health sao publicas e nao exigem headers de autenticacao.

### `GET /api/health/live`

Confirma que o processo da API esta respondendo.

Resposta `200`:

```json
{
  "success": true,
  "status": "ok",
  "service": "calendar-platform"
}
```

### `GET /api/health/ready`

Valida se as dependencias necessarias estao prontas.

Resposta `200`:

```json
{
  "success": true,
  "status": "ready",
  "service": "calendar-platform",
  "checks": {}
}
```

Retorna `503 SERVICE_NOT_READY` quando uma dependencia obrigatoria falha. Use
`live` para liveness e `ready` para readiness de deploy ou monitoramento.

## Autenticacao e sessao

### `POST /api/auth/token`

Emite token opaco local. Esta rota e publica, mas possui rate limit de login.

#### Token tecnico

Use para automacao autenticada por credencial do consumer:

```json
{
  "grant_type": "trusted_application",
  "credential_id": "<credential_id>",
  "client_secret": "<client_secret>",
  "source_system": "calendar_global",
  "context": {}
}
```

#### Token em nome de usuario Entra

Use quando uma operacao precisa das permissoes de uma pessoa:

```json
{
  "grant_type": "trusted_application_user",
  "credential_id": "<credential_id>",
  "client_secret": "<client_secret>",
  "source_system": "calendar_global",
  "user_assertion": {
    "provider": "microsoft_entra",
    "token_type": "id_token",
    "token": "<id_token_do_usuario>"
  },
  "context": {}
}
```

`user_assertion.token_type` aceita `id_token` ou `access_token`, conforme a
configuracao do ambiente. Prefira o ID token humano esperado pela integracao.

Resposta `200`:

```json
{
  "success": true,
  "data": {
    "token": "<token-opaco-local>",
    "token_type": "Bearer",
    "expires_at": "2026-06-12T18:00:00+00:00",
    "refresh_expires_at": "2026-06-12T18:15:00+00:00",
    "auth_mode": "trusted_application_user",
    "session": {
      "id": "00000000-0000-4000-8000-000000000000",
      "session_chain_id": "11111111-1111-4111-8111-111111111111",
      "expires_at": "2026-06-12T18:00:00+00:00",
      "refresh_expires_at": "2026-06-12T18:15:00+00:00",
      "absolute_expires_at": "2026-06-12T18:00:00+00:00"
    },
    "consumer": {
      "consumer_id": "calendar_global",
      "display_name": "Calendar Global",
      "source_system": "calendar_global"
    },
    "scopes": ["events.read", "events.write"],
    "operations": ["events.read", "events.create", "events.update"]
  }
}
```

Erros especificos:

- `401 APP_AUTH_INVALID_CREDENTIALS`: credencial tecnica invalida.
- `401 APP_AUTH_USER_ASSERTION_INVALID`: token humano invalido ou expirado.
- `403 APP_AUTH_CALENDAR_ACCOUNT_NOT_FOUND`: usuario sem Conta Outlook local.
- `403 APP_AUTH_CALENDAR_ACCOUNT_DISABLED`: conta desabilitada.
- `403 APP_AUTH_CALENDAR_ACCOUNT_PROFILE_MISSING`: conta sem perfil.

### `GET /api/auth/me`

Requer apenas uma sessao operacional valida. Retorna a identidade resolvida,
permissoes efetivas e limites da sessao.

Resposta `200`:

```json
{
  "success": true,
  "data": {
    "auth_mode": "trusted_application_user",
    "subject_type": "calendar_account",
    "calendar_account_id": "00000000-0000-4000-8000-000000000000",
    "owner_email": "usuario@empresa.com",
    "display_name": "Usuario Empresa",
    "source_system": "calendar_global",
    "consumer": {
      "consumer_id": "calendar_global",
      "display_name": "Calendar Global",
      "enabled": true
    },
    "user": {
      "calendar_account_id": "00000000-0000-4000-8000-000000000000",
      "email": "usuario@empresa.com",
      "display_name": "Usuario Empresa",
      "name": "Usuario Empresa",
      "entra_object_id": "00000000-0000-4000-8000-000000000000",
      "entra_tenant_id": "00000000-0000-4000-8000-000000000000",
      "calendar_access_profile": "own_write_team_sector_write"
    },
    "permissions": [],
    "scopes": ["events.read"],
    "operations": ["events.read"],
    "session": {
      "issued_at": "2026-06-12T10:00:00+00:00",
      "expires_at": "2026-06-12T18:00:00+00:00",
      "refresh_expires_at": "2026-06-12T18:15:00+00:00",
      "absolute_expires_at": "2026-06-12T18:00:00+00:00",
      "session_chain_id": "00000000-0000-4000-8000-000000000000",
      "last_seen_at": "2026-06-12T10:10:00+00:00"
    }
  }
}
```

### `POST /api/auth/refresh`

Rotaciona o token atual. Envie o token a renovar no header
`Authorization: Bearer <token-opaco-local>`. A rota nao possui body.

Resposta `200` retorna um novo `token`, `expires_at`, `refresh_expires_at`,
`absolute_expires_at`, `session_chain_id`, `auth_mode` e `source_system`.

O refresh revoga o token anterior e nao ultrapassa `absolute_expires_at`. Por
padrao, sessoes de usuario possuem limite absoluto de 8 horas e sessoes
tecnicas de 24 horas. Apos o limite absoluto, obtenha uma nova sessao em
`POST /api/auth/token`.

Erros especificos:

- `APP_SESSION_REFRESH_EXPIRED`: janela de refresh encerrada.
- `APP_SESSION_ABSOLUTE_EXPIRED`: limite absoluto da cadeia encerrado.
- erros de consumer, conta ou perfil quando a permissao deixou de existir.

### `POST /api/auth/logout`

Revoga a sessao bearer atual. Nao exige body.

Resposta `200`:

```json
{
  "success": true,
  "data": {
    "revoked": true
  }
}
```

## Contas Outlook

Estas rotas exigem scope `sync.admin`. O cadastro e a governanca da conta sao
separados das rotas de sincronizacao.

### `POST /api/calendar-accounts`

Cadastra uma Conta Outlook, resolve seu snapshot organizacional e enfileira um
full sync inicial.

Body obrigatorio:

```json
{
  "owner_email": "usuario@empresa.com",
  "sync_enabled": true,
  "panel_access_enabled": true,
  "calendar_access_profile": "global_read_write",
  "panel_access_notes": "Cadastro criado pelo sistema externo."
}
```

Resposta `201`:

```json
{
  "success": true,
  "data": {
    "account": {
      "id": "00000000-0000-4000-8000-000000000000",
      "owner_email": "usuario@empresa.com",
      "sync_enabled": true,
      "panel_access_enabled": true,
      "panel_access_status": "active",
      "calendar_access_profile": "global_read_write",
      "panel_access_notes": "Cadastro criado pelo sistema externo.",
      "team_code": "team-id",
      "sector_code": "sector-id",
      "organization_resolution_status": "resolved"
    },
    "initial_sync": {
      "sync_job_id": "11111111-1111-4111-8111-111111111111",
      "operation": "sync_full_account",
      "status": "pending"
    }
  }
}
```

Erros especificos:

- `409 CALENDAR_ACCOUNT_ALREADY_EXISTS`: conta ja cadastrada; use `PATCH`.
- `422 CALENDAR_ACCOUNT_PROFILE_INVALID`: perfil inexistente.
- `403 FORBIDDEN`: ator sem permissao para cadastrar a conta.

### `PATCH /api/calendar-accounts/{id}`

Atualiza a governanca de uma conta existente. Todos os campos abaixo sao
obrigatorios, exceto `panel_access_notes`.

```json
{
  "sync_enabled": true,
  "panel_access_enabled": true,
  "calendar_access_profile": "global_read_write",
  "panel_access_notes": "Cadastro atualizado pelo sistema externo."
}
```

Resposta `200`:

```json
{
  "success": true,
  "data": {
    "account": {
      "id": "00000000-0000-4000-8000-000000000000",
      "owner_email": "usuario@empresa.com",
      "sync_enabled": true,
      "panel_access_enabled": true,
      "panel_access_status": "active",
      "calendar_access_profile": "global_read_write",
      "panel_access_notes": "Cadastro atualizado pelo sistema externo.",
      "team_code": "team-id",
      "sector_code": "sector-id",
      "organization_resolution_status": "resolved"
    },
    "revoked_sessions": 0
  }
}
```

Alteracoes de acesso podem revogar sessoes administrativas da conta. Esta rota
nao executa sync. A listagem do painel administrativo pode levar ate o proximo
ciclo de atualizacao da tela para refletir a alteracao.

Erros especificos:

- `404 CALENDAR_ACCOUNT_NOT_FOUND`: referencia nao encontrada.
- `422 CALENDAR_ACCOUNT_PROFILE_INVALID`: perfil inexistente.
- `403 FORBIDDEN`: ator sem permissao sobre a conta.

### Perfis de calendario

Os codigos podem ser alterados no painel. A integracao deve usar os codigos
vigentes do ambiente.

| Codigo | Significado |
| --- | --- |
| `own_read_only` | Propria conta: somente leitura |
| `own_read_write` | Propria conta: leitura e escrita |
| `own_write_team_sector_read` | Propria escrita, equipe/setor leitura |
| `own_write_team_sector_write` | Propria/equipe/setor: leitura e escrita |
| `own_write_team_read` | Propria escrita, equipe leitura |
| `global_read_write` | Todos os calendarios: leitura e escrita |

## Eventos e calendario

### Contrato canonico de evento

Rotas que retornam eventos usam o mesmo objeto canonico. Os principais campos
sao:

| Campo | Descricao |
| --- | --- |
| `id` | UUID canonico local |
| `calendar_account_id`, `owner_email` | Conta proprietaria |
| `team_code`, `team_name`, `sector_code`, `sector_name`, `leader_email` | Snapshot organizacional |
| `event_type` | `personal_event`, `home_office`, `holiday` ou `blackout_period` |
| `authority`, `source_system` | Autoridade e origem registradas |
| `title`, `description`, `description_format` | Conteudo |
| `starts_at`, `ends_at`, `timezone`, `is_all_day` | Periodo |
| `status` | `active` ou `cancelled` |
| `location`, `locations`, `attendees` | Local e participantes |
| `response_requested`, `allow_new_time_proposals`, `hide_attendees` | Opcoes de convite |
| `importance`, `sensitivity`, `show_as` | Opcoes do calendario |
| `is_online_meeting`, `online_meeting_provider`, `online_meeting` | Reuniao online |
| `recurrence`, `response_status`, `organizer`, `is_organizer` | Dados Graph normalizados |
| `publication`, `publication_diagnostics` | Estado de publicacao assincrona |
| `created_at`, `updated_at`, `deleted_at` | Auditoria temporal |

Escritas no Microsoft Graph sao assincronas. Depois de criar, alterar, excluir
ou executar uma acao, use `publication`, telemetry ou sync status para
acompanhar a conclusao.

### Campos aceitos na criacao e atualizacao

`POST /api/events` exige:

- `owner_email` ou `calendar_account_id`;
- `event_type`, `title`, `starts_at`, `ends_at`, `timezone` e `is_all_day`.

Campos opcionais:

- `description`, `external_reference`, `idempotency_key`, `metadata`;
- `description_format`: `text` ou `html`;
- `response_requested`, `allow_new_time_proposals`, `hide_attendees`;
- `importance`: `low`, `normal` ou `high`;
- `sensitivity`: `normal`, `personal`, `private` ou `confidential`;
- `show_as`: `free`, `tentative`, `busy`, `oof`, `working_elsewhere` ou
  `unknown`;
- `location` e `locations`, com `display_name` e endereco opcional;
- `attendees`, com `email`, `name` opcional e `type` `required` ou `optional`;
- `is_online_meeting` e `online_meeting_provider`;
- `recurrence`;
- `organization`, quando o consumer puder fornecer contexto organizacional.

Exemplo completo:

```json
{
  "owner_email": "usuario@empresa.com",
  "event_type": "personal_event",
  "title": "Reuniao de projeto",
  "description": "Alinhamento semanal",
  "starts_at": "2026-06-12T13:00:00-03:00",
  "ends_at": "2026-06-12T14:00:00-03:00",
  "timezone": "America/Sao_Paulo",
  "is_all_day": false,
  "idempotency_key": "sistema-externo-123",
  "attendees": [
    {
      "email": "convidado@empresa.com",
      "name": "Convidado",
      "type": "required"
    }
  ],
  "is_online_meeting": true,
  "online_meeting_provider": "teams_for_business"
}
```

Recorrencia usa `pattern` e `range`. Tipos de pattern:
`daily`, `weekly`, `absolute_monthly`, `relative_monthly`, `absolute_yearly` e
`relative_yearly`. Tipos de range: `end_date`, `no_end` e `numbered`.

`PATCH /api/events/{eventId}` aceita os mesmos campos mutaveis, todos opcionais.
Nao permite trocar diretamente a conta proprietaria nem o `idempotency_key`.

### `GET /api/events`

Requer scope/operation `events.read`.

Query opcional:

- `event_type`, `status`;
- `calendar_account_id` ou `owner_email`;
- `team_code`, `sector_code`;
- `starts_at`, `ends_at`.

```http
GET /api/events?owner_email=usuario%40empresa.com&starts_at=2026-06-01T00:00:00-03:00&ends_at=2026-07-01T00:00:00-03:00
```

Resposta `200`:

```json
{
  "success": true,
  "data": {
    "items": [
      {
        "id": "00000000-0000-4000-8000-000000000000",
        "owner_email": "usuario@empresa.com",
        "event_type": "personal_event",
        "title": "Reuniao de projeto",
        "starts_at": "2026-06-12T13:00:00-03:00",
        "ends_at": "2026-06-12T14:00:00-03:00",
        "timezone": "America/Sao_Paulo",
        "status": "active"
      }
    ]
  }
}
```

Filtros sempre sao intersectados com os grants do ator. Conta, equipe ou setor
inexistente retorna `404`; filtro existente sem eventos no periodo resulta em
lista vazia. A rota nao faz bootstrap nem consulta Graph em tempo real.

### `POST /api/events`

Requer scope `events.write` e operation `events.create`. Envie o body descrito
em "Campos aceitos na criacao e atualizacao".

Resposta `201`: objeto canonico do evento em `data`.

Erros especificos:

- conta nao cadastrada ou fora do grant;
- `422 VALIDATION_FAILED` para periodo, timezone, recorrencia ou campos invalidos;
- conflito de `idempotency_key`, quando aplicavel.

### `GET /api/events/{eventId}`

Requer scope/operation `events.read`. Resposta `200`: objeto canonico em `data`.
Retorna `404` quando o evento nao existe ou nao pode ser visto pelo ator.

### `PATCH /api/events/{eventId}`

Requer scope `events.write` e operation `events.update`. Envie somente os campos
que devem mudar.

```json
{
  "title": "Novo titulo",
  "starts_at": "2026-06-12T14:00:00-03:00",
  "ends_at": "2026-06-12T15:00:00-03:00",
  "timezone": "America/Sao_Paulo"
}
```

Resposta `200`: objeto canonico atualizado em `data`. Pode retornar `404`,
`422 VALIDATION_FAILED` ou erro de conflito/estado quando a publicacao Graph nao
permite a alteracao.

### `DELETE /api/events/{eventId}`

Requer scope `events.write` e operation `events.delete`. Nao possui body. Aceita
a query booleana opcional `force_delete`. Eventos Calendar Global em que a
conta e organizadora e possui participantes devem usar
`POST /api/events/{eventId}/cancel`; use `force_delete=true` somente para
confirmar uma exclusao direta consciente.

Quando ha exclusao assincrona no Graph, retorna `202`:

```json
{
  "success": true,
  "data": {
    "sync_job_id": "00000000-0000-4000-8000-000000000000",
    "operation": "graph_calendar_global_delete",
    "status": "pending"
  }
}
```

Pode retornar `204` sem body quando somente a remocao local for necessaria.
Retorna `404` quando o evento nao existe ou esta fora do grant.

### `POST /api/events/{eventId}/respond`

Requer scope/operation `events.respond`. Use para um participante responder ao
convite.

```json
{
  "owner_email": "usuario@empresa.com",
  "action": "tentative",
  "comment": "Vou confirmar em breve.",
  "send_response": true,
  "proposed_new_time": {
    "starts_at": "2026-06-12T15:00:00-03:00",
    "ends_at": "2026-06-12T16:00:00-03:00",
    "timezone": "America/Sao_Paulo"
  }
}
```

`action` aceita `accept`, `decline` ou `tentative`. `proposed_new_time` e
permitido somente em `decline` e `tentative`.

### `POST /api/events/{eventId}/cancel`

Requer scope/operation `events.cancel` e somente pode ser executado pelo
organizador.

```json
{
  "owner_email": "organizador@empresa.com",
  "comment": "Reuniao cancelada."
}
```

### `POST /api/events/{eventId}/forward`

Requer scope/operation `events.forward`.

```json
{
  "owner_email": "usuario@empresa.com",
  "comment": "Encaminhando para acompanhamento.",
  "recipients": [
    {
      "email": "destinatario@empresa.com",
      "name": "Destinatario"
    }
  ]
}
```

`recipients` exige ao menos um email e nao aceita duplicados.

As tres rotas de acao retornam `202` com:

```json
{
  "success": true,
  "data": {
    "sync_job_id": "00000000-0000-4000-8000-000000000000",
    "operation": "graph_calendar_global_respond",
    "status": "pending"
  }
}
```

Erros especificos das acoes incluem evento sem link Graph ativo, ator sem
participacao adequada, tentativa de responder como organizador, cancelamento
por nao organizador, destinatarios invalidos e `422 VALIDATION_FAILED`.

### `GET /api/events/{eventId}/telemetry`

Requer scope `sync.read` e operation `telemetry.read`. Disponivel para eventos
Calendar Global ou eventos sincronizados com link Graph.

Query opcional:

- `limit`: `1` a `100`, padrao `20`;
- `include_payload`: padrao `false`;
- `include_audit`: padrao `true`;
- `include_errors`: padrao `true`.

Resposta `200`:

```json
{
  "success": true,
  "data": {
    "event": {},
    "publication": {},
    "publication_diagnostics": {},
    "reconciliation": {},
    "event_link": {},
    "sync_jobs": [],
    "integration_errors": [],
    "audit_logs": [],
    "timeline": [],
    "summary": {
      "current_state": "completed",
      "has_active_graph_link": true,
      "has_pending_operation": false,
      "has_failed_operation": false,
      "last_success_at": "2026-06-12T16:00:00+00:00",
      "last_failure_at": null,
      "recommended_action": "none"
    }
  }
}
```

Payloads sao sanitizados. Retorna `404` quando o evento nao existe, esta fora
do grant ou nao e elegivel para telemetry.

### `GET /api/calendar-view`

Requer scope/operation `events.read`. Consulta exclusivamente o read model local
e nunca chama Graph em tempo real.

Query obrigatoria:

- `starts_at`;
- `ends_at`, posterior a `starts_at`.

Filtros opcionais: `calendar_account_id`, `owner_email`, `team_code` e
`sector_code`.

```http
GET /api/calendar-view?starts_at=2026-06-01T00:00:00-03:00&ends_at=2026-07-01T00:00:00-03:00&owner_email=usuario%40empresa.com
```

Resposta `200`:

```json
{
  "success": true,
  "data": {
    "starts_at": "2026-06-01T00:00:00-03:00",
    "ends_at": "2026-07-01T00:00:00-03:00",
    "items": []
  }
}
```

Os itens seguem o contrato canonico. Grants sao aplicados automaticamente.
Conta, equipe ou setor inexistente retorna `404`; filtro existente sem eventos
no periodo produz janela vazia. Intervalo invalido retorna
`422 VALIDATION_FAILED`.

## Sincronizacao

### Requisitos de autorizacao

`GET /api/sync-status` exige scope/operation `sync.read`. As demais rotas desta
secao exigem scope `sync.admin` e a operation indicada.

Por padrao, operacoes administrativas de sync exigem
`trusted_application_user` com escrita sobre a conta alvo. Token tecnico
`trusted_application` pode ficar bloqueado mesmo contendo `sync.admin`.

### `GET /api/sync-status`

Query opcional: `owner_email`, `team_code` e `sector_code`. A resposta e
automaticamente restrita aos grants do ator.

Resposta `200`:

```json
{
  "success": true,
  "data": {
    "pending_jobs": 1,
    "failed_jobs": 0,
    "last_job": {},
    "account_statuses": [],
    "reprocessable_jobs": []
  }
}
```

### Resposta padrao de operacao aceita

Full, incremental e reprocessamento retornam `202`:

```json
{
  "success": true,
  "data": {
    "sync_job_id": "00000000-0000-4000-8000-000000000000",
    "operation": "sync_full_account",
    "status": "pending"
  }
}
```

Erros comuns dessas rotas:

- `404 CALENDAR_ACCOUNT_NOT_REGISTERED`: conta nao cadastrada;
- `404` para job inexistente;
- `403 FORBIDDEN`: escrita, scope ou operation insuficiente;
- `409` ou erro de estado quando a operacao nao pode ser executada;
- `429` para rate limit interno.

### `POST /api/sync/accounts/{calendarAccountId}/full`

Exige operation `sync.full`. Nao possui body. Busca novamente o estado completo
da conta, atualiza o snapshot local e os checkpoints aplicaveis.

Resposta: operacao aceita com `operation: sync_full_account`.

### `POST /api/sync/accounts/{calendarAccountId}/incremental`

Exige operation `sync.incremental`. Nao possui body. Usa o checkpoint delta da
conta para buscar alteracoes desde o ultimo sync.

Resposta: operacao aceita com `operation: sync_incremental_account`.

### `POST /api/sync/accounts/{calendarAccountId}/range`

Exige operation `sync.range`. Busca o calendarView Graph no intervalo informado,
sem alterar o checkpoint delta.

```json
{
  "starts_at": "2026-06-01T00:00:00-03:00",
  "ends_at": "2026-06-30T23:59:59-03:00"
}
```

Resposta `202`:

```json
{
  "success": true,
  "data": {
    "sync_job_id": "00000000-0000-4000-8000-000000000000",
    "operation": "sync_range_account",
    "status": "pending",
    "starts_at": "2026-06-01T00:00:00-03:00",
    "ends_at": "2026-06-30T23:59:59-03:00"
  }
}
```

Intervalo ausente ou invalido retorna `422 VALIDATION_FAILED`.

### `DELETE /api/sync/accounts/{calendarAccountId}`

Exige operation `sync.account.archive`. Nao possui body. Desabilita sync e
aplica soft delete sem remover o historico operacional.

Resposta `200`:

```json
{
  "success": true,
  "data": {
    "calendar_account_id": "00000000-0000-4000-8000-000000000000",
    "owner_email": "usuario@empresa.com",
    "sync_enabled": false,
    "status": "archived",
    "operation": "archive_calendar_account",
    "archived_at": "2026-06-12T16:00:00+00:00"
  }
}
```

### `POST /api/sync/accounts/{calendarAccountId}/recover`

Exige operation `sync.recover`. Nao chama Graph nem apaga eventos, links ou
checkpoints. Limpa buckets internos de rate limit e pode encerrar jobs ativos
travados.

Body opcional:

```json
{
  "clear_rate_limit": true,
  "fail_active_jobs": true,
  "force": false,
  "min_age_seconds": 300
}
```

`min_age_seconds` aceita `0` a `86400`. Use `force: true` somente quando for
necessario encerrar jobs ativos imediatamente.

Resposta `200`:

```json
{
  "success": true,
  "data": {
    "calendar_account_id": "00000000-0000-4000-8000-000000000000",
    "owner_email": "usuario@empresa.com",
    "operation": "sync_account_recovery",
    "force": false,
    "min_age_seconds": 300,
    "rate_limit_buckets_cleared": 1,
    "rate_limit_identifiers_cleared": ["usuario@empresa.com"],
    "active_sync_jobs_marked_failed": 1,
    "failed_sync_job_ids": [],
    "active_sync_jobs_remaining": 0,
    "active_sync_job_ids": []
  }
}
```

### `POST /api/sync/jobs/{syncJobId}/reprocess`

Exige operation `sync.job.reprocess`. Nao possui body. O ator precisa ter
escrita sobre a conta vinculada ao job.

Resposta `202`: operacao aceita, com o novo `sync_job_id`, a operation original
e status `pending`.

Retorna `404` para job inexistente ou invisivel ao ator e erro de estado quando
o job nao e reprocessavel.

## Fluxos recomendados

### Cadastro e primeira leitura

1. Emitir token em `POST /api/auth/token`.
2. Cadastrar a conta em `POST /api/calendar-accounts`.
3. Acompanhar o job em `GET /api/sync-status`.
4. Consultar a janela em `GET /api/calendar-view`.

### Operacao de evento

1. Confirmar scopes e operations em `GET /api/auth/me`.
2. Criar ou alterar o evento.
3. Acompanhar `publication` no evento ou usar telemetry.
4. Reprocessar somente quando o diagnostico indicar falha reprocessavel.

### Renovacao de sessao

1. Renovar antes de `refresh_expires_at`.
2. Substituir imediatamente o token antigo pelo novo.
3. Obter nova sessao em `POST /api/auth/token` ao atingir
   `absolute_expires_at`.

## Diagnostico

Ao investigar uma falha, registre de forma sanitizada:

- metodo e rota, sem token;
- status HTTP e `error_code`;
- `request_id`;
- `source_system`;
- identificador local da conta, evento ou job;
- horario da chamada com offset.

Nao registre `Authorization`, `client_secret`, tokens Entra/Graph, token opaco
local ou hashes.
