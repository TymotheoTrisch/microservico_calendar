# Integracao Externa

Documento central para integradores externos. Consolida o guia pratico, a referencia completa de rotas, entradas, saidas, erros, autenticacao, token de usuario e contrato operacional. O contrato canonico continua em docs/api/openapi.yaml.


## Guia pratico de integracao

## Visao Geral

Sistemas terceiros integram com a plataforma por consumers cadastrados, credenciais locais e tokens opacos emitidos pelo microservico. O contrato e canonico: integradores enviam eventos genericos e a plataforma decide persistencia, publicacao, sync, auditoria e reconciliacao.

## Conceitos

- Consumer: identidade operacional cadastrada no painel ou via comando.
- Credential: `credential_id + client_secret` local para emissao de token.
- Grants: recursos que o consumer pode acessar.
- Scopes: capacidades amplas, como `events.read`, `events.write`, `sync.read`.
- Operations: acoes explicitas, como `events.create` ou `sync.incremental`.
- `source_system`: origem de auditoria e contexto.
- `metadata`: dados adicionais do integrador.
- `metadata.graph_publication_profile`: perfil de publicacao Graph quando aplicavel.

## Fluxo De Integracao

1. Criar consumer no painel administrativo.
2. Criar credencial local e guardar o `client_secret` em cofre seguro.
3. Configurar grants, scopes e operations.
4. Autenticar em `/api/auth/token`.
5. Enviar eventos com payload canonico.
6. Consultar eventos, calendar view e sync status.
7. Acompanhar telemetry, jobs e integration errors.
8. Reprocessar jobs quando o suporte indicar.

## Payload Generico De Evento

```json
{
  "source_system": "external_partner",
  "title": "Evento externo",
  "description": "Evento enviado por sistema terceiro",
  "starts_at": "2026-06-23T09:00:00-03:00",
  "ends_at": "2026-06-23T10:00:00-03:00",
  "show_as": "busy",
  "is_all_day": false,
  "metadata": {
    "external_reference": "EXT-123",
    "graph_publication_profile": "default"
  }
}
```

Exemplos de `source_system`:

- `external_partner`
- `erp_system`
- `hr_system`
- `internal_admin`
- `microsoft_graph`

## Autenticacao

Use o token opaco retornado pelo microservico:

```http
Authorization: Bearer <opaque_token>
X-Source-System: external_partner
```

O `X-Source-System` deve corresponder ao consumer autenticado. Ele nao concede permissao sozinho.

## Boas Praticas

- Use `show_as` para disponibilidade.
- Use `is_all_day` para dia inteiro.
- Use `metadata.external_reference` para rastrear id externo.
- Nao envie secrets em payloads de evento.
- Armazene `client_secret` apenas no backend do integrador.
- Implemente retry com backoff para falhas transientes.
- Trate `request_id` e `correlation_id` como dados de suporte.
- Consulte OpenAPI para campos obrigatorios e respostas.

## Erros Comuns

- Header `X-Source-System` diferente do consumer autenticado.
- Credential revogada, expirada ou de consumer desabilitado.
- Scope ou operation ausente.
- Grant insuficiente para a conta ou evento alvo.
- Perfil Graph indisponivel para publicacao.
- Evento sem link de provider para acoes que exigem Graph.

Contrato completo: [api/openapi.yaml](api/openapi.yaml).


## Referencia completa da API externa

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
X-Source-System: external_partner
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
  "source_system": "external_partner",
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
  "source_system": "external_partner",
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
      "consumer_id": "external_partner",
      "display_name": "External Partner",
      "source_system": "external_partner"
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
    "source_system": "external_partner",
    "consumer": {
      "consumer_id": "external_partner",
      "display_name": "External Partner",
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
- `title`, `starts_at`, `ends_at`, `timezone` e `is_all_day`.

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
  "title": "Reuniao de projeto",
  "description": "Alinhamento semanal",
  "starts_at": "2026-06-12T13:00:00-03:00",
  "ends_at": "2026-06-12T14:00:00-03:00",
  "timezone": "America/Sao_Paulo",
  "is_all_day": false,
  "show_as": "busy",
  "idempotency_key": "sistema-externo-123",
  "metadata": {
    "graph_publication_profile": "default"
  },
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

- `status`;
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
        "source_system": "external_partner",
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
a query booleana opcional `force_delete`. Eventos External Partner em que a
conta e organizadora e possui participantes devem usar
`POST /api/events/{eventId}/cancel`; use `force_delete=true` somente para
confirmar uma exclusao direta consciente.

Quando ha exclusao assincrona no Graph, retorna `202`:

```json
{
  "success": true,
  "data": {
    "sync_job_id": "00000000-0000-4000-8000-000000000000",
    "operation": "graph_event_delete",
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
    "operation": "graph_event_respond",
    "status": "pending"
  }
}
```

Erros especificos das acoes incluem evento sem link Graph ativo, ator sem
participacao adequada, tentativa de responder como organizador, cancelamento
por nao organizador, destinatarios invalidos e `422 VALIDATION_FAILED`.

### `GET /api/events/{eventId}/telemetry`

Requer scope `sync.read` e operation `telemetry.read`. Disponivel para eventos
External Partner ou eventos sincronizados com link Graph.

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

Parametro opcional de performance:

- `projection=calendar`: retorna apenas os campos essenciais para desenhar uma
  tela de calendario (`id`, conta, titulo, datas, status, localizacao e
  snapshot organizacional). Use esta opcao em sistemas externos que precisam
  listar eventos em calendario.
- Sem `projection`, ou com `projection=full`, a rota preserva o contrato
  completo com campos tecnicos como metadata, participantes, recorrencia,
  publicacao e diagnosticos.

```http
GET /api/calendar-view?starts_at=2026-06-01T00:00:00-03:00&ends_at=2026-07-01T00:00:00-03:00&owner_email=usuario%40empresa.com&projection=calendar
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


## Guia completo da API operacional

## Objetivo

Este guia consolida a parte da API mais usada pelos consumidores internos para a cobertura completa de eventos do Graph no fluxo `external_partner`. Ele complementa a OpenAPI com contexto operacional, comportamento assincrono e persistencia local.

## Visao geral da cobertura atual

O microservico nao expoe o contrato bruto do Microsoft Graph. Todas as rotas usam um modelo canonico interno e publicam para o Graph por jobs assincronos quando o evento pertence ao consumidor `external_partner`.

A API cobre:

- criacao, atualizacao, exclusao e leitura de eventos `source_system=external_partner`
- leitura detalhada por `GET /api/events/{eventId}`
- RSVP por `respond`
- cancelamento por `cancel`
- encaminhamento por `forward`
- convidados, local principal, lista de locais, reuniao online e recorrencia da serie mestre
- preservacao desses campos no sync incremental vindo do Graph

Fora do escopo operacional atual:

- anexos
- rotas dedicadas de ocorrencias e instancias de recorrencia
- webhooks/subscriptions

## Matriz rapida de rotas

| Rota | Metodo | Scope | Consumidor autorizado |
| --- | --- | --- | --- |
| `/api/events` | `POST` | `events.write` | Qualquer consumer com scopes, operations e grants compativeis |
| `/api/events/{eventId}` | `PATCH` | `events.write` | Qualquer consumer com scopes, operations e grants compativeis |
| `/api/events/{eventId}` | `DELETE` | `events.write` | Qualquer consumer com scopes, operations e grants compativeis |
| `/api/events` | `GET` | `events.read` | Qualquer consumer com scopes, operations e grants compativeis |
| `/api/events/{eventId}` | `GET` | `events.read` | Qualquer consumer com scopes, operations e grants compativeis |
| `/api/events/{eventId}/telemetry` | `GET` | `sync.read` + `telemetry.read` | Qualquer consumer com scopes, operations e grants compativeis |
| `/api/events/{eventId}/respond` | `POST` | `events.respond` | Qualquer consumer com scopes, operations e grants compativeis |
| `/api/events/{eventId}/cancel` | `POST` | `events.cancel` | Qualquer consumer com scopes, operations e grants compativeis |
| `/api/events/{eventId}/forward` | `POST` | `events.forward` | Qualquer consumer com scopes, operations e grants compativeis |
| `/api/calendar-view` | `GET` | `events.read` | Qualquer consumer com scopes, operations e grants compativeis |
| `/api/sync-status` | `GET` | `sync.read` | Qualquer consumer com scopes, operations e grants compativeis |
| `/api/sync/accounts/{calendarAccountId}/full` | `POST` | `sync.admin` + `sync.full` | Qualquer consumer com scopes, operations e grants compativeis |
| `/api/sync/accounts/{calendarAccountId}/incremental` | `POST` | `sync.admin` + `sync.incremental` | Qualquer consumer com scopes, operations e grants compativeis |
| `/api/sync/accounts/{calendarAccountId}/range` | `POST` | `sync.admin` + `sync.range` | Qualquer consumer com scopes, operations e grants compativeis |
| `/api/sync/accounts/{calendarAccountId}/recover` | `POST` | `sync.admin` + `sync.recover` | Qualquer consumer com scopes, operations e grants compativeis |
| `/api/sync/accounts/{calendarAccountId}` | `DELETE` | `sync.admin` + `sync.account.archive` | Qualquer consumer com scopes, operations e grants compativeis |
| `/api/sync/jobs/{syncJobId}/reprocess` | `POST` | `sync.admin` + `sync.job.reprocess` | Qualquer consumer com scopes, operations e grants compativeis |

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

Use para criar evento do External Partner com publicacao assincrona no Graph.

Aceita token local em modo dual. Para operacoes de lider/usuario, use `grant_type=trusted_application_user`; a permissao vem do perfil da `calendar_account` do ator e do calendario alvo. `source_system` e contexto/auditoria e nao amplia permissao.

Exemplo:

```json
{
  "owner_email": "employee@example.com",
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
  "external_reference": "external-partner-create-1",
  "idempotency_key": "external-partner-create-1",
  "metadata": {
    "source": "manual-test",
    "graph_publication_profile": "default"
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

Aceita token local em modo dual. Para `trusted_application_user`, o ator precisa ter permissao de escrita sobre o calendario alvo do evento. A API nao exige igualdade entre `source_system` do ator e do evento como fronteira principal; regras funcionais de Graph e origem continuam preservadas.

### `DELETE /api/events/{eventId}`

Use para solicitar a exclusao do evento. Para eventos sem publicacao Graph ativa, a remocao local pode ser aplicada imediatamente conforme as regras de seguranca do evento.

Aceita somente token local. Para `trusted_application_user`, o ator precisa ter permissao de delete sobre o calendario alvo. Tokens locais `trusted_application` tecnicos sao restritos para escrita por padrao.

Para `source_system=external_partner` com `event_link` Microsoft Graph ativo, o DELETE nao remove imediatamente o evento da listagem canonica ativa. A API agenda um job `graph_event_delete` e o evento continua consultavel com `publication_diagnostics.operation_state=pending` enquanto o worker ainda nao confirmou a exclusao no Graph. Se a chamada ao Graph falhar, o evento permanece consultavel e `publication_diagnostics.operation_state` passa a indicar `failed` ou `retrying`, conforme a falha registrada. So depois de sucesso no Graph o worker faz o soft delete local, marca o read model como deletado e atualiza o `event_link` para `deleted`.

Para `source_system=external_partner`, eventos organizados pela conta dona e com participantes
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

Endpoint operacional para suporte e observabilidade de eventos `source_system=external_partner`.

Scope: `sync.read`

Operacao: `telemetry.read`

Regras:

- consumidores em modo dual: `external_partner` e `hr_system`;
- `trusted_application_user` usa o escopo do perfil da `calendar_account` autenticada;
- `trusted_application` tecnico exige grant explicito `sync.read` + `telemetry.read`;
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
      "source_system": "external_partner",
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

Para External Partner, `team_code` e `sector_code` sao snapshots locais resolvidos a partir dos grupos Entra ID do usuario durante bootstrap e sync full/incremental/range. Eles nao sao consultados online no Graph durante a leitura. `team_code` e `sector_code` guardam IDs estaveis dos grupos; `team_name` e `sector_name` guardam os `displayName` correspondentes.

Quando `owner_email` e informado, a rota filtra somente uma `calendar_account` ja existente. Se a conta nao existir, retorna lista vazia; GET nao cria `calendar_account`, nao resolve grupos Entra ID e nao chama Microsoft Graph.

## Novas rotas de acao sobre eventos do Graph

### `POST /api/events/{eventId}/respond`

Objetivo: responder convite como a propria conta vinculada ao evento.

Scope: `events.respond`

Operacao: `events.respond`. Em token local humano (`trusted_application_user`), exige perfil com escrita sobre a conta vinculada ao evento. Token local tecnico (`trusted_application`) fica bloqueado para esta acao por padrao. O job Graph continua com `source_system=external_partner`; o `source_system` do chamador fica em auditoria.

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

Operacao: `events.cancel`. Em token local humano (`trusted_application_user`), exige perfil com escrita sobre a conta vinculada ao evento. Cancelamento e acao de organizador, nao delete local. O job Graph continua com `source_system=external_partner`; o `source_system` do chamador fica em auditoria.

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

Operacao: `events.forward`. Em token local humano (`trusted_application_user`), exige perfil com escrita sobre a conta vinculada ao evento. Token local tecnico (`trusted_application`) fica bloqueado por padrao. O job Graph continua com `source_system=external_partner`; o `source_system` do chamador fica em auditoria.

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
Authorization: Bearer <token_opaco_emitido_pelo_microservico>
```

Direcao alvo: `X-Source-System` pode ser enviado como contexto auxiliar, mas a identidade do consumidor vem do token opaco emitido pelo proprio microservico depois de `POST /api/auth/token`.

Estado atual validado: `GET /api/events`, `GET /api/events/{eventId}`, `GET /api/calendar-view`, `GET /api/sync-status`, escritas principais (`POST/PATCH/DELETE /api/events`), acoes Graph (`respond`, `cancel`, `forward`), `GET /api/events/{eventId}/telemetry` e as rotas administrativas `/api/sync*` aceitam token opaco local emitido por `/api/auth/token`. JWT Entra M2M de consumidor nao e aceito nas rotas operacionais.

Em runtime, as politicas tecnicas continuam vindo das tabelas `api_consumers`, `api_consumer_scopes`, `api_consumer_operations` e `api_consumer_grants`. Para `trusted_application_user`, os escopos de leitura e escrita vem do perfil da `calendar_account` autenticada. `source_system` segue como contexto e nao amplia permissao.

Comandos de base para credenciais locais:

```bash
php artisan auth:service-credentials:create external_partner --json
php artisan auth:service-credentials:list
php artisan auth:service-credentials:revoke <credential_id> --reason=rotation
```

Login operacional local tecnico:

```http
POST /api/auth/token
Content-Type: application/json

{
  "grant_type": "trusted_application",
  "credential_id": "external_partner-xxxxxxxxxxxxxxxx",
  "client_secret": "__SECRET_EXIBIDO_APENAS_NA_CRIACAO__",
  "source_system": "external_partner"
}
```

Use `POST /api/auth/token` para login tecnico operacional.

Para operacoes feitas por lider/usuario, use `grant_type=trusted_application_user`. O microservico valida a integracao local e o token Microsoft/Entra do usuario em `user_assertion`, resolve a `calendar_account` e emite um token opaco proprio com permissoes derivadas de `calendar_access_profile_id`.

Exemplo:

```json
{
  "grant_type": "trusted_application_user",
  "credential_id": "hr_system-xxxxxxxxxxxxxxxx",
  "client_secret": "__SECRET_EXIBIDO_APENAS_NA_CRIACAO__",
  "source_system": "hr_system",
  "user_assertion": {
    "provider": "microsoft_entra",
    "token_type": "id_token",
    "token": "__TOKEN_MICROSOFT_DO_USUARIO__"
  }
}
```

O token retornado ja pode ser usado nas rotas operacionais migradas, incluindo leitura, escrita principal, acoes Graph, telemetry operacional e sync administrativo. Para `/api/sync*`, use `trusted_application_user` quando a chamada representa acao de lider/operador; o ator precisa ter escrita sobre a `calendar_account` alvo. Token local tecnico `trusted_application` fica bloqueado para executar sync por padrao.

Rotas de sessao local ja disponiveis:

```http
GET  /api/auth/me
POST /api/auth/refresh
POST /api/auth/logout
```

`refresh` deve substituir o token antigo pelo token novo. `logout` revoga somente a sessao atual. O `client_secret` da integracao e usado apenas em `POST /api/auth/token`, nao nas chamadas seguintes.

HR System e External Partner devem seguir o mesmo modelo de permissao para lideres/operadores. O microservico decide se a chamada pode criar, atualizar ou deletar eventos em calendarios de terceiros por grants, nao pelo valor de `source_system`.

As listagens tambem aplicam autorizacao por recurso. Em `GET /api/events`, `GET /api/calendar-view` e `GET /api/sync-status`, o backend intersecta os filtros do caller com o escopo do ator autenticado. Para anterior/`trusted_application`, esse escopo vem de grants do consumer; para `trusted_application_user`, vem do perfil da `calendar_account` do lider/operador. Filtros de query string apenas restringem; nunca ampliam acesso.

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

- `docs/INTEGRATION_GUIDE.md`
- `docs/INTEGRATION_GUIDE.md`
- `docs/FUNCTIONALITIES.md`
- `docs/DEPLOYMENT.md`
- `docs/api/openapi.yaml`


## Fluxo de token operacional de usuario

Este documento descreve como HR System, External Partner e outros sistemas terceiros devem autenticar usuarios no microservico para executar requests operacionais. Esse fluxo e separado do login do painel administrativo.

## Resumo da arquitetura

Existem duas identidades diferentes em uma chamada:

- **aplicacao consumidora**: HR System ou External Partner, identificada por `credential_id`, `client_secret` e `source_system`;
- **usuario humano**: identificado por um token Microsoft Entra valido enviado em `user_assertion`.

O token Microsoft Entra e usado apenas como prova temporaria da identidade humana durante a criacao da sessao operacional. Depois da troca, a aplicacao usa somente o token opaco emitido pelo microservico.

```text
Usuario
  |
  | login Microsoft Entra
  v
Aplicacao externa
  |
  | credential_id + client_secret + token Entra do usuario
  v
POST /api/auth/token
  |
  | token opaco do microservico
  v
Requests operacionais com Authorization: Bearer <token_opaco>
```

## Diferenca entre os grants

### `trusted_application_user`

Representa uma acao executada por uma aplicacao confiavel em nome de um usuario humano.

O microservico valida:

1. a credencial local da aplicacao;
2. assinatura, tenant, issuer, audience e validade do token Entra;
3. `oid`, `tid` e email do usuario;
4. a existencia e o estado da `calendar_account`;
5. o `calendar_access_profile_id` do usuario.

As permissoes resultantes pertencem ao usuario autenticado e ao perfil configurado para ele. Esse e o grant correto para leitura, escrita, acoes de calendario e sync iniciados por lider ou operador.

Os seguintes dados da aplicacao permanecem fixos ate rotacao ou revogacao:

```text
credential_id
client_secret
source_system
```

O `user_assertion.token` muda conforme o login ou renovacao Microsoft do usuario. A mesma credencial da aplicacao pode ser usada para varios usuarios, mas cada usuario deve fornecer sua propria assercao Entra e receber sua propria sessao opaca do microservico.

Nao compartilhe um token opaco `trusted_application_user` entre usuarios.

### `trusted_application`

Representa somente a aplicacao tecnica, sem identidade humana.

O microservico valida:

```text
credential_id
client_secret
source_system
```

Nao existe `user_assertion`. As permissoes vem exclusivamente dos grants tecnicos do consumer.

Esse grant deve ser restrito a operacoes realmente automaticas e sem usuario presente, como leitura tecnica, health, telemetry ou processamento agendado explicitamente autorizado. No modelo atual, escrita, acoes Graph e sync administrativo ficam bloqueados por padrao para esse grant.

Nao use `trusted_application` para contornar a autorizacao de um usuario humano.

## Quando emitir uma sessao operacional

A aplicacao externa nao precisa chamar `/api/auth/token` a cada request.

Fluxo recomendado:

1. O usuario entra na aplicacao externa pelo Microsoft Entra.
2. A aplicacao externa mantem a sessao do usuario e o cache Microsoft usando MSAL ou Microsoft.Identity.Web.
3. Somente quando o usuario executar uma funcionalidade que usa o microservico, o backend consumidor verifica se ja possui um token opaco operacional valido para aquele usuario.
4. Se existir token opaco valido, reutiliza-o.
5. Se o token estiver perto de expirar e ainda estiver dentro de `refresh_expires_at`, chama `POST /api/auth/refresh` e substitui o token antigo.
6. Se nao houver sessao operacional valida ou renovavel, ou se `absolute_expires_at` tiver sido atingido, adquire silenciosamente uma assercao Entra atual do usuario e chama `POST /api/auth/token` com `trusted_application_user`.
7. Se a aquisicao silenciosa exigir interacao, solicita novo login ou consentimento Microsoft ao usuario.

Portanto, o token Entra nao deve ser guardado indefinidamente para ser reutilizado em todos os logins do microservico. Ele expira e pode deixar de representar as politicas atuais do tenant. Use a biblioteca Microsoft para cache e renovacao, e obtenha uma assercao valida quando precisar criar uma nova sessao operacional.

## Como o token Entra retorna no login Microsoft

Use o fluxo **Authorization Code com OpenID Connect e PKCE**, implementado por uma biblioteca Microsoft:

- SPA: `@azure/msal-browser`;
- backend .NET: `Microsoft.Identity.Web` ou MSAL.NET;
- outras plataformas: biblioteca MSAL correspondente.

Fluxo simplificado:

1. A aplicacao redireciona o navegador para `/authorize`.
2. O usuario autentica no Microsoft Entra.
3. O Entra redireciona para a `redirect_uri` cadastrada, enviando um `code` curto e de uso unico.
4. A biblioteca troca o `code` no endpoint `/token`.
5. O resultado da biblioteca contem a conta autenticada, expiracao e tokens aplicaveis, incluindo o `id_token` quando OpenID Connect foi solicitado.

Nao implemente manualmente a chamada ao `/authorize` nem a troca do authorization code quando uma biblioteca MSAL estiver disponivel.

O `id_token` identifica o usuario para a aplicacao cliente. Sua claim `aud` normalmente e o Application (client) ID do App Registration que realizou o login. Para o microservico aceitar esse token como `user_assertion`, essa audience deve estar em `APP_AUTH_ENTRA_ALLOWED_AUDIENCES`.

O microservico atual aceita:

```json
{
  "provider": "microsoft_entra",
  "token_type": "id_token",
  "token": "__ID_TOKEN_VALIDO_DO_USUARIO__"
}
```

Ele tambem aceita `token_type=access_token`, desde que o token possua as claims humanas exigidas e sua audience esteja permitida. Para uma integracao mais formal, o TI pode expor uma API/scope deanterior destinado ao microservico e emitir um access token para essa audience. No estado atual, o `id_token` do App Registration permitido e suficiente para a troca.

## Fluxo para SPA com backend proprio

Esse e o desenho recomendado quando HR System ou External Partner possuem frontend SPA e backend:

```text
SPA                         Backend consumidor              Microservico
 |                                  |                            |
 | login MSAL com PKCE              |                            |
 |<--- resultado do login ----------|                            |
 |                                  |                            |
 | request funcional + contexto ---->|                            |
 |                                  | adquire/recebe assercao     |
 |                                  | Entra valida do usuario     |
 |                                  |                            |
 |                                  | POST /api/auth/token ------>|
 |                                  | credential_id + secret      |
 |                                  | + user_assertion            |
 |                                  |<----- token opaco ----------|
 |                                  |                            |
 |                                  | request operacional ------->|
 |                                  | Authorization: Bearer opaco |
```

Regras:

- o `client_secret` local da integracao existe somente no backend consumidor;
- o navegador nunca chama `/api/auth/token` com o `client_secret`;
- o backend guarda o token opaco por usuario/sessao;
- o token Entra bruto nao deve ser salvo em logs, banco funcional ou payload de auditoria;
- a SPA deve deixar o MSAL administrar o cache Microsoft;
- quando necessario, a SPA pode enviar uma assercao Entra valida ao seu proprio backend por HTTPS, que imediatamente realiza a troca e descarta a assercao bruta.

## Fluxo para aplicacao web com login no backend

Quando o login Microsoft e concluido no backend da aplicacao consumidora:

1. Use Authorization Code flow com um confidential client.
2. Deixe Microsoft.Identity.Web ou MSAL administrar o token cache.
3. Relacione o cache a sessao ou ao usuario autenticado.
4. No primeiro uso do microservico, tente adquirir silenciosamente um token atual.
5. Chame `/api/auth/token` no backend, adicionando a credencial local da integracao.
6. Guarde somente a sessao operacional opaca necessaria para os requests seguintes.

O token cache Microsoft deve ser protegido e, quando persistido ou distribuido, criptografado e isolado por usuario/sessao. Nao armazene tokens Microsoft em texto puro.

## Request de login humano no microservico

```http
POST /api/auth/token
Content-Type: application/json
Accept: application/json
```

```json
{
  "grant_type": "trusted_application_user",
  "credential_id": "hr_system-xxxxxxxxxxxxxxxx",
  "client_secret": "__SECRET_LOCAL_DA_INTEGRACAO__",
  "source_system": "hr_system",
  "user_assertion": {
    "provider": "microsoft_entra",
    "token_type": "id_token",
    "token": "__ID_TOKEN_VALIDO_DO_USUARIO__"
  },
  "context": {
    "request_origin": "calendar_operation"
  }
}
```

A resposta contem um token opaco do microservico:

```json
{
  "success": true,
  "data": {
    "token": "__TOKEN_OPACO_DO_MICROSSERVICO__",
    "token_type": "Bearer",
    "expires_at": "2026-06-06T12:00:00Z",
    "refresh_expires_at": "2026-06-06T12:15:00Z",
    "auth_mode": "trusted_application_user",
    "user": {
      "email": "usuario@empresa.com",
      "calendar_access_profile": "own_write_team_sector_write"
    }
  }
}
```

Use o token opaco nas chamadas seguintes:

```http
Authorization: Bearer __TOKEN_OPACO_DO_MICROSSERVICO__
X-Source-System: hr_system
```

## Armazenamento recomendado

### Credencial fixa da aplicacao

Guardar no backend consumidor em secret manager, cofre de segredos ou variavel protegida:

- `credential_id`;
- `client_secret`;
- `source_system`.

O `client_secret` deve ter rotacao, nunca deve ir ao navegador e nunca deve aparecer em logs.

### Token Microsoft Entra do usuario

- Preferir o token cache da biblioteca MSAL.
- Adquirir silenciosamente uma assercao atual quando uma nova sessao operacional precisar ser criada.
- Nao guardar o token bruto em banco funcional, logs ou auditoria.
- Nao reutilizar token expirado.
- Nao tratar o `id_token` como token permanente de sessao da aplicacao.

### Token opaco do microservico

- Guardar server-side, associado ao usuario e ao consumer.
- Guardar `expires_at` e `refresh_expires_at`.
- Guardar `absolute_expires_at` e `session_chain_id`.
- Reutilizar enquanto valido.
- Substituir atomicamente depois de `/api/auth/refresh`, pois o token anterior e revogado.
- Ao receber `APP_SESSION_ABSOLUTE_EXPIRED`, obter nova assercao Entra e realizar novo login operacional.
- Ao receber `429`, respeitar o header `Retry-After`.
- Revogar com `/api/auth/logout` quando a sessao funcional terminar.
- Nao compartilhar entre usuarios.

Uma chave de cache adequada seria semelhante a:

```text
operational_session:{consumer_id}:{entra_tenant_id}:{entra_object_id}
```

O valor deve ser criptografado ou protegido pelo mecanismo de secrets/sessao do backend.

## Configuracao necessaria no App Registration

Validar com o TI:

- tenant igual ao `APP_AUTH_ENTRA_TENANT_ID`;
- App Registration apropriado para o tipo de aplicacao;
- redirect URIs exatas de desenvolvimento e producao;
- Authorization Code flow com PKCE para SPA;
- scopes OIDC `openid`, `profile` e `email`;
- usuarios atribuidos ao Enterprise Application, se a politica exigir;
- claim de email utilizavel: `preferred_username`, `email` ou `upn`;
- Application (client) ID ou audience da API incluido em `APP_AUTH_ENTRA_ALLOWED_AUDIENCES`;
- politica de Conditional Access e MFA compativel com o fluxo interativo e a aquisicao silenciosa.

O App Registration usado para login humano nao precisa de `client_credentials` para esse fluxo. `client_credentials` representa somente a aplicacao e nao retorna identidade humana.

## Restricoes e decisoes de seguranca

- `trusted_application_user` e o padrao para acoes iniciadas por usuario.
- `trusted_application` deve permanecer restrito a automacoes explicitamente autorizadas.
- A aplicacao pode reutilizar sua credencial fixa, mas deve usar uma assercao Entra valida do usuario ao criar uma nova sessao humana.
- Depois da troca, reutilize o token opaco do microservico; nao envie o token Entra em cada request operacional.
- `source_system` e contexto e auditoria; ele nao concede permissao.
- Nunca aceite email, `actor_email` ou identificador enviado no payload como prova de identidade.
- Nunca exponha o `client_secret` local no frontend.

## Referencias Microsoft

- Authorization Code flow com OpenID Connect e PKCE: https://learn.microsoft.com/en-us/entra/identity-platform/v2-oauth2-auth-code-flow
- Claims do ID token e audience: https://learn.microsoft.com/en-us/entra/identity-platform/id-token-claims-reference
- Aquisicao e cache de tokens com MSAL: https://learn.microsoft.com/en-us/entra/identity-platform/msal-acquire-cache-tokens
