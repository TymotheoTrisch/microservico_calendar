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
    "application": {
      "consumer_id": "calendar_global",
      "display_name": "Calendário",
      "source_system": "calendar_global"
    },
    "user": {
      "calendar_account_id": "3fa85f64-5717-4562-b3fc-2c963f66afa6",
      "email": "user@example.com",
      "name": "string",
      "entra_object_id": "string",
      "entra_tenant_id": "string",
      "calendar_access_profile": "string"
    },
    "permissions": [],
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

```json
{
  "success": true,
  "data": {
    "token": "string",
    "token_type": "Bearer",
    "expires_at": "2026-06-24T14:28:57.580Z",
    "refresh_expires_at": "2026-06-24T14:28:57.580Z",
    "absolute_expires_at": "2026-06-24T14:28:57.580Z",
    "session_chain_id": "3fa85f64-5717-4562-b3fc-2c963f66afa6",
    "auth_mode": "trusted_application",
    "source_system": "home_office"
  }
}
```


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

Esta secao e a referencia unica das rotas externas de eventos. As leituras usam
o banco/read model local e nao chamam Microsoft Graph em tempo real. Escritas e
acoes que precisam do Outlook/Graph sao assincronas: a API persiste a intencao,
cria `sync_job` e retorna imediatamente.

### Matriz rapida de eventos

| Metodo | Rota | Scope | Operation | Body |
| --- | --- | --- | --- | --- |
| `GET` | `/api/events` | `events.read` | `events.read` | Nao |
| `POST` | `/api/events` | `events.write` | `events.create` | Sim |
| `GET` | `/api/events/{eventId}` | `events.read` | `events.read` | Nao |
| `PATCH` | `/api/events/{eventId}` | `events.write` | `events.update` | Sim |
| `DELETE` | `/api/events/{eventId}` | `events.write` | `events.delete` | Nao |
| `POST` | `/api/events/{eventId}/respond` | `events.respond` | `events.respond` | Sim |
| `POST` | `/api/events/{eventId}/cancel` | `events.cancel` | `events.cancel` | Sim |
| `POST` | `/api/events/{eventId}/forward` | `events.forward` | `events.forward` | Sim |
| `GET` | `/api/events/{eventId}/telemetry` | `sync.read` | `telemetry.read` | Nao |
| `GET` | `/api/calendar-view` | `events.read` | `events.read` | Nao |

### Contrato canonico de evento

Rotas que retornam eventos usam o objeto canonico abaixo. Nem todo campo e
aceito em escrita; campos como `publication`, `response_status`,
`online_meeting`, `organizer`, `created_at` e `updated_at` sao derivados pelo
microservico, pelo read model ou pelo Graph.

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

### Campos aceitos em `POST` e `PATCH`

`POST /api/events` exige `owner_email` ou `calendar_account_id`, alem de
`title`, `starts_at`, `ends_at`, `timezone` e `is_all_day`.

`PATCH /api/events/{eventId}` aceita os mesmos campos mutaveis, todos opcionais,
exceto `calendar_account_id`, `owner_email` e `idempotency_key`, que nao devem
ser usados para trocar a conta proprietaria ou a chave de idempotencia depois da
criacao.

| Campo de entrada | Obrigatorio no POST | Aceito no PATCH | Observacao |
| --- | --- | --- | --- |
| `calendar_account_id` | Condicional | Nao | UUID local da conta, fallback interno |
| `owner_email` | Condicional | Nao | Preferencial para integracao externa |
| `title` | Sim | Sim | Texto ate 255 caracteres |
| `description` | Nao | Sim | Texto livre ou HTML conforme `description_format` |
| `description_format` | Nao | Sim | `text` ou `html`; padrao `text` |
| `starts_at`, `ends_at` | Sim | Sim | ISO 8601; `ends_at` deve ser posterior |
| `timezone` | Sim | Sim | Identificador IANA, ex. `America/Sao_Paulo` |
| `is_all_day` | Sim | Sim | Dia inteiro exige inicio/fim a meia-noite no fuso |
| `external_reference` | Nao | Sim | Referencia externa do integrador |
| `idempotency_key` | Nao | Nao | Apenas na criacao |
| `metadata` | Nao | Sim | Nao enviar secrets; pode conter `graph_publication_profile` |
| `response_requested` | Nao | Sim | Padrao `true` |
| `allow_new_time_proposals` | Nao | Sim | Padrao `true` |
| `hide_attendees` | Nao | Sim | Padrao `false` |
| `importance` | Nao | Sim | `low`, `normal`, `high`; padrao `normal` |
| `sensitivity` | Nao | Sim | `normal`, `personal`, `private`, `confidential` |
| `show_as` | Nao | Sim | `free`, `tentative`, `busy`, `oof`, `working_elsewhere`, `unknown` |
| `location.display_name` | Nao | Sim | Obrigatorio quando `location` for enviado |
| `location.address.*` | Nao | Sim | `street`, `city`, `state`, `postal_code`, `country_or_region` |
| `locations[].display_name` | Nao | Sim | Obrigatorio em cada item |
| `attendees[].email` | Nao | Sim | Obrigatorio em cada participante |
| `attendees[].name` | Nao | Sim | Opcional |
| `attendees[].type` | Nao | Sim | `required` ou `optional`; padrao `required` |
| `is_online_meeting` | Nao | Sim | Padrao `false` |
| `online_meeting_provider` | Nao | Sim | `teams_for_business`, `skype_for_business`, `skype_for_consumer`, `unknown` |
| `recurrence` | Nao | Sim | Serie mestre; ocorrencias dedicadas ainda sao parciais |
| `organization.*` | Nao | Sim | `team_code`, `team_name`, `sector_code`, `sector_name`, `leader_email`, `external_identifiers` |

Recorrencia usa `recurrence.pattern` e `recurrence.range`. Pattern aceita
`daily`, `weekly`, `absolute_monthly`, `relative_monthly`, `absolute_yearly` e
`relative_yearly`. Range aceita `end_date`, `no_end` e `numbered`.

### Resposta canonica resumida

```json
{
  "success": true,
  "data": {
    "id": "00000000-0000-4000-8000-000000000000",
    "calendar_account_id": "11111111-1111-4111-8111-111111111111",
    "owner_email": "usuario@empresa.com",
    "source_system": "external_partner",
    "title": "Reuniao de projeto",
    "starts_at": "2026-06-12T13:00:00-03:00",
    "ends_at": "2026-06-12T14:00:00-03:00",
    "timezone": "America/Sao_Paulo",
    "is_all_day": false,
    "status": "active",
    "publication": {
      "provider": "microsoft_graph",
      "provider_event_id": "AAMkAG...",
      "status": "linked",
      "last_synced_at": "2026-06-12T16:00:00-03:00"
    }
  }
}
```

### `POST /api/events`

Cria um evento canonico local e, quando aplicavel, agenda publicacao assincrona
no Microsoft Graph. Use `trusted_application_user` para operacoes iniciadas por
lider/usuario; o ator precisa ter escrita sobre o calendario alvo.

Headers:

```http
Authorization: Bearer <token-opaco-local>
X-Source-System: external_partner
Accept: application/json
Content-Type: application/json
```

Body completo de referencia:

```json
{
  "owner_email": "usuario@empresa.com",
  "title": "Reuniao global semanal",
  "description": "<p>Pauta semanal.</p>",
  "description_format": "html",
  "starts_at": "2026-06-12T13:00:00-03:00",
  "ends_at": "2026-06-12T14:00:00-03:00",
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
      "street": "Rua Central, 100",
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
      "display_name": "Link Teams"
    }
  ],
  "attendees": [
    {
      "email": "convidado@empresa.com",
      "name": "Convidado",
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
      "start_date": "2026-06-12",
      "end_date": "2026-07-31",
      "recurrence_time_zone": "America/Sao_Paulo"
    }
  },
  "external_reference": "external-partner-create-1",
  "idempotency_key": "external-partner-create-1",
  "metadata": {
    "source": "manual-test",
    "graph_publication_profile": "default"
  },
  "organization": {
    "team_code": "2a5177bd-5739-4702-8e48-7a6d2455c08b",
    "team_name": "Equipe A",
    "sector_code": "6a3d0e3e-1122-4d53-bfc2-35dd5bc39afa",
    "sector_name": "Setor Suporte",
    "leader_email": "lider@empresa.com",
    "external_identifiers": {
      "employee_id": "EMP-001"
    }
  }
}
```

Resposta `201`: evento canonico em `data`.

Erros especificos:

| HTTP | Codigo | Quando ocorre |
| --- | --- | --- |
| `403` | `FORBIDDEN` | Scope, operation, perfil ou grant sem escrita |
| `404` | `CALENDAR_ACCOUNT_NOT_FOUND` | Conta alvo nao existe ou nao esta ativa |
| `422` | `VALIDATION_FAILED` | Campo invalido, periodo inconsistente, timezone invalido ou recorrencia invalida |
| `429` | rate limit | Excesso de chamadas |

### `GET /api/events`

Lista eventos locais do escopo do ator. A rota nao consulta Graph online,
nao cria `calendar_account` e nao resolve grupos Entra em tempo real.

Headers:

```http
Authorization: Bearer <token-opaco-local>
X-Source-System: external_partner
Accept: application/json
```

Query opcional:

| Parametro | Descricao |
| --- | --- |
| `status` | `active` ou `cancelled` |
| `calendar_account_id` | UUID local da conta |
| `owner_email` | Email da conta, URL-encoded quando necessario |
| `team_code`, `sector_code` | Filtros do snapshot organizacional local |
| `starts_at`, `ends_at` | Janela ISO 8601 |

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

Erros especificos: `404 CALENDAR_ACCOUNT_NOT_FOUND`, `TEAM_NOT_FOUND` ou
`SECTOR_NOT_FOUND` quando o filtro informado nao existe no banco local. Se o
filtro existe mas nao ha eventos, retorna `items: []`.

### `GET /api/events/{eventId}`

Retorna o detalhe canonico completo do evento, incluindo participantes, local,
recorrencia, reuniao online, publicacao e diagnosticos quando existirem.

Headers:

```http
Authorization: Bearer <token-opaco-local>
X-Source-System: external_partner
Accept: application/json
```

Path:

| Parametro | Descricao |
| --- | --- |
| `eventId` | UUID canonico local do evento |

Body: nao possui.

Resposta `200`: evento canonico em `data`.

Erros especificos:

| HTTP | Codigo | Quando ocorre |
| --- | --- | --- |
| `403` | `FORBIDDEN` | Ator sem leitura sobre o evento |
| `404` | `CALENDAR_EVENT_NOT_FOUND` | Evento inexistente, removido ou fora do grant |

### `PATCH /api/events/{eventId}`

Atualiza campos canonicos de um evento. Campos omitidos permanecem inalterados.
Use `attendees: []` para remover convidados, `locations: []` para limpar locais
e `location: null` para remover o local principal.

Headers:

```http
Authorization: Bearer <token-opaco-local>
X-Source-System: external_partner
Accept: application/json
Content-Type: application/json
```

Body:

```json
{
  "title": "Novo titulo",
  "starts_at": "2026-06-12T14:00:00-03:00",
  "ends_at": "2026-06-12T15:00:00-03:00",
  "timezone": "America/Sao_Paulo",
  "show_as": "busy",
  "attendees": [
    {
      "email": "novo.convidado@empresa.com",
      "type": "optional"
    }
  ]
}
```

Resposta `200`: evento canonico atualizado em `data`.

Erros especificos: `404 CALENDAR_EVENT_NOT_FOUND`, `403 FORBIDDEN`,
`422 VALIDATION_FAILED` e erros de estado quando a alteracao nao pode ser
publicada ou executada com seguranca.

### `DELETE /api/events/{eventId}`

Solicita a exclusao de um evento. Para eventos com publicacao Graph ativa, a
exclusao pode ser assincrona e acompanhada por `publication_diagnostics`,
telemetry ou sync status.

Headers:

```http
Authorization: Bearer <token-opaco-local>
X-Source-System: external_partner
Accept: application/json
```

Query opcional:

| Parametro | Descricao |
| --- | --- |
| `force_delete=true` | Confirma exclusao direta quando o evento e uma reuniao organizada pela conta dona e possui participantes |

Body: nao possui.

Resposta `202`, quando a operacao Graph foi enfileirada:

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

Resposta `204`: sem body, quando somente remocao local for necessaria.

Informacao util: se a intencao for cancelar uma reuniao Outlook com notificacao
aos participantes, use `POST /api/events/{eventId}/cancel`. `DELETE` representa
exclusao; `cancel` representa cancelamento de reuniao pelo organizador.

Erros especificos:

| HTTP | Codigo | Quando ocorre |
| --- | --- | --- |
| `403` | `FORBIDDEN` | Ator sem escrita/delete |
| `404` | `CALENDAR_EVENT_NOT_FOUND` | Evento inexistente ou fora do grant |
| `422` | `VALIDATION_FAILED` | `force_delete` necessario ou query invalida |
| `422` | `GRAPH_EVENT_LINK_NOT_FOUND` | Quando a semantica exige link Graph e ele nao existe |

### `POST /api/events/{eventId}/respond`

Responde um convite como a propria conta vinculada ao evento. Nao deve ser usado
pelo organizador para responder ao proprio evento.

Headers:

```http
Authorization: Bearer <token-opaco-local>
X-Source-System: external_partner
Accept: application/json
Content-Type: application/json
```

Body:

```json
{
  "owner_email": "usuario@empresa.com",
  "action": "tentative",
  "comment": "Posso participar com ajuste.",
  "send_response": true,
  "proposed_new_time": {
    "starts_at": "2026-06-12T15:00:00-03:00",
    "ends_at": "2026-06-12T16:00:00-03:00",
    "timezone": "America/Sao_Paulo"
  }
}
```

Campos:

| Campo | Obrigatorio | Descricao |
| --- | --- | --- |
| `owner_email` | Nao | Deve bater com a conta dona quando informado |
| `action` | Sim | `accept`, `decline` ou `tentative` |
| `comment` | Nao | Comentario enviado na resposta |
| `send_response` | Nao | Padrao `true` |
| `proposed_new_time` | Nao | Permitido somente em `decline` e `tentative` |

Resposta `202`:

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

Erros especificos: evento sem link Graph ativo, ator sem participacao no evento,
organizador tentando responder ao proprio evento, `owner_email` divergente ou
`422 VALIDATION_FAILED`.

### `POST /api/events/{eventId}/cancel`

Cancela uma reuniao no Graph a partir do contexto do organizador. Esta rota nao
e delete local; ela registra cancelamento e notifica participantes conforme o
provider.

Headers:

```http
Authorization: Bearer <token-opaco-local>
X-Source-System: external_partner
Accept: application/json
Content-Type: application/json
```

Body:

```json
{
  "owner_email": "organizador@empresa.com",
  "comment": "Reuniao cancelada."
}
```

Campos:

| Campo | Obrigatorio | Descricao |
| --- | --- | --- |
| `owner_email` | Nao | Deve bater com a conta dona quando informado |
| `comment` | Nao | Comentario do cancelamento, ate 5000 caracteres |

Resposta `202`:

```json
{
  "success": true,
  "data": {
    "sync_job_id": "00000000-0000-4000-8000-000000000000",
    "operation": "graph_event_cancel",
    "status": "pending"
  }
}
```

Erros especificos: evento sem link Graph ativo, ator nao organizador, evento
fora do grant, `owner_email` divergente ou `422 VALIDATION_FAILED`.

### `POST /api/events/{eventId}/forward`

Encaminha um convite existente pelo Microsoft Graph/Outlook para novos
destinatarios. Esta rota nao adiciona participantes ao evento canonico e nao
altera `attendees`; para alterar participantes, use `PATCH /api/events/{eventId}`.

Headers:

```http
Authorization: Bearer <token-opaco-local>
X-Source-System: external_partner
Accept: application/json
Content-Type: application/json
```

Body:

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

Campos:

| Campo | Obrigatorio | Descricao |
| --- | --- | --- |
| `owner_email` | Nao | Deve bater com a conta dona quando informado |
| `comment` | Nao | Comentario do encaminhamento |
| `recipients` | Sim | Lista com ao menos um destinatario |
| `recipients[].email` | Sim | Email valido, sem duplicidade |
| `recipients[].name` | Nao | Nome amigavel |

Resposta `202`:

```json
{
  "success": true,
  "data": {
    "sync_job_id": "00000000-0000-4000-8000-000000000000",
    "operation": "graph_event_forward",
    "status": "pending"
  }
}
```

Erros especificos: evento sem link Graph ativo, evento sem contexto de
organizador/participantes, destinatarios duplicados ou invalidos,
`owner_email` divergente, evento fora do grant ou `422 VALIDATION_FAILED`.

### `GET /api/events/{eventId}/telemetry`

Retorna diagnostico operacional local do evento para suporte: publicacao,
diagnosticos, link Graph, ultimos jobs, erros, auditoria e linha do tempo.
Payloads sensiveis sao sanitizados.

Headers:

```http
Authorization: Bearer <token-opaco-local>
X-Source-System: external_partner
Accept: application/json
```

Query opcional:

| Parametro | Padrao | Descricao |
| --- | --- | --- |
| `limit` | `20` | Entre `1` e `100` |
| `include_payload` | `false` | Inclui payload sanitizado dos jobs |
| `include_audit` | `true` | Inclui logs de auditoria |
| `include_errors` | `true` | Inclui integration errors |

Resposta `200`:

```json
{
  "success": true,
  "data": {
    "event": {},
    "publication": {},
    "publication_diagnostics": {},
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

Erros especificos: `404 CALENDAR_EVENT_NOT_FOUND` para evento inexistente,
inacessivel ou nao elegivel para telemetry; `403 FORBIDDEN` para falta de
`sync.read` ou `telemetry.read`.

### `GET /api/calendar-view`

Consulta janela consolidada para tela de calendario. Use esta rota para montar
calendarios externos quando precisar do contrato canonico completo em leitura
local.

Headers:

```http
Authorization: Bearer <token-opaco-local>
X-Source-System: external_partner
Accept: application/json
```

Query:

| Parametro | Obrigatorio | Descricao |
| --- | --- | --- |
| `starts_at` | Sim | Inicio da janela em ISO 8601 |
| `ends_at` | Sim | Fim da janela, posterior a `starts_at` |
| `calendar_account_id` | Nao | UUID local da conta |
| `owner_email` | Nao | Email da conta |
| `team_code`, `sector_code` | Nao | Filtros de snapshot organizacional |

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
    "items": [
      {
        "id": "00000000-0000-4000-8000-000000000000",
        "calendar_account_id": "11111111-1111-4111-8111-111111111111",
        "owner_email": "usuario@empresa.com",
        "team_code": "2a5177bd-5739-4702-8e48-7a6d2455c08b",
        "team_name": "Equipe A",
        "sector_code": "6a3d0e3e-1122-4d53-bfc2-35dd5bc39afa",
        "sector_name": "Setor Suporte",
        "leader_email": null,
        "organization_resolution_status": "resolved",
        "authority": "external",
        "source_system": "external_partner",
        "title": "Reuniao de projeto",
        "description": null,
        "starts_at": "2026-06-12T13:00:00-03:00",
        "ends_at": "2026-06-12T14:00:00-03:00",
        "timezone": "America/Sao_Paulo",
        "is_all_day": false,
        "status": "active",
        "idempotency_key": "external-123",
        "external_reference": "crm-123",
        "metadata": {},
        "description_format": "text",
        "response_requested": true,
        "allow_new_time_proposals": false,
        "hide_attendees": false,
        "importance": "normal",
        "sensitivity": "normal",
        "show_as": "busy",
        "location": {
          "display_name": "Sala principal"
        },
        "locations": [],
        "attendees": [],
        "is_online_meeting": false,
        "online_meeting_provider": "unknown",
        "online_meeting": null,
        "recurrence": null,
        "response_status": null,
        "organizer": null,
        "is_organizer": null,
        "publication": {},
        "publication_diagnostics": {},
        "created_at": "2026-06-12T12:00:00+00:00",
        "updated_at": "2026-06-12T12:00:00+00:00",
        "deleted_at": null
      }
    ]
  }
}
```

Os itens usam o mesmo contrato canonico de evento retornado por `GET /api/events`,
com participantes, metadata, recorrencia, publicacao e diagnosticos locais.

Erros especificos: `404 CALENDAR_ACCOUNT_NOT_FOUND`, `TEAM_NOT_FOUND` ou
`SECTOR_NOT_FOUND` quando o filtro informado nao existe; `422 VALIDATION_FAILED`
para intervalo invalido. Filtro existente sem eventos retorna janela vazia.

## Sincronizacao

### Matriz rapida de sync

| Metodo | Rota | Scope | Operation | Body |
| --- | --- | --- | --- | --- |
| `GET` | `/api/sync-status` | `sync.read` | `sync.read` | Nao |
| `DELETE` | `/api/sync/accounts/{calendarAccountId}` | `sync.admin` | `sync.account.archive` | Nao |
| `POST` | `/api/sync/accounts/{calendarAccountId}/full` | `sync.admin` | `sync.full` | Nao |
| `POST` | `/api/sync/accounts/{calendarAccountId}/incremental` | `sync.admin` | `sync.incremental` | Nao |
| `POST` | `/api/sync/accounts/{calendarAccountId}/range` | `sync.admin` | `sync.range` | Sim |
| `POST` | `/api/sync/accounts/{calendarAccountId}/recover` | `sync.admin` | `sync.recover` | Opcional |
| `POST` | `/api/sync/jobs/{syncJobId}/reprocess` | `sync.admin` | `sync.job.reprocess` | Nao |

`{calendarAccountId}` aceita UUID interno ou `owner_email` URL-encoded. Por
padrao, operacoes administrativas de sync exigem `trusted_application_user` com
escrita sobre a conta alvo. Token tecnico `trusted_application` pode ficar
bloqueado mesmo contendo `sync.admin`.

### `GET /api/sync-status`

Consulta status agregado de sync por conta e jobs reprocessaveis. A resposta e
sempre restrita aos grants do ator.

Headers:

```http
Authorization: Bearer <token-opaco-local>
X-Source-System: external_partner
Accept: application/json
```

Query opcional: `owner_email`, `team_code` e `sector_code`.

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

Full, incremental, range e reprocessamento retornam `202` com o novo job:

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

| HTTP | Codigo | Quando ocorre |
| --- | --- | --- |
| `403` | `FORBIDDEN` | Scope, operation, perfil ou grant insuficiente |
| `404` | `CALENDAR_ACCOUNT_NOT_REGISTERED` | Conta nao cadastrada no microservico |
| `404` | sync job inexistente | Job nao existe ou esta invisivel para o ator |
| `409` | erro de estado | Operacao nao pode ser executada ou reprocessada |
| `422` | `VALIDATION_FAILED` | Body invalido nas rotas com body |
| `429` | rate limit | Limite interno excedido |

### `POST /api/sync/accounts/{calendarAccountId}/full`

Solicita full sync da conta. Busca novamente o estado completo no Graph,
atualiza snapshot local e checkpoints aplicaveis.

Headers:

```http
Authorization: Bearer <token-opaco-local>
X-Source-System: external_partner
Accept: application/json
```

Body: nao possui.

Resposta `202`: operacao aceita com `operation: sync_full_account`.

### `POST /api/sync/accounts/{calendarAccountId}/incremental`

Solicita incremental sync. Usa o checkpoint delta da conta para buscar
alteracoes desde o ultimo sync.

Headers:

```http
Authorization: Bearer <token-opaco-local>
X-Source-System: external_partner
Accept: application/json
```

Body: nao possui.

Resposta `202`: operacao aceita com `operation: sync_incremental_account`.

### `POST /api/sync/accounts/{calendarAccountId}/range`

Solicita sync por intervalo. Busca o calendarView Graph no periodo informado,
sem alterar o checkpoint delta.

Headers:

```http
Authorization: Bearer <token-opaco-local>
X-Source-System: external_partner
Accept: application/json
Content-Type: application/json
```

Body:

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

### `DELETE /api/sync/accounts/{calendarAccountId}`

Arquiva uma Conta Outlook. Desabilita sync e aplica soft delete sem remover o
historico operacional.

Headers:

```http
Authorization: Bearer <token-opaco-local>
X-Source-System: external_partner
Accept: application/json
```

Body: nao possui.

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

Recupera estado operacional local de sync. Nao chama Graph e nao apaga eventos,
links ou checkpoints. Pode limpar buckets de rate limit interno e marcar jobs
ativos antigos como failed.

Headers:

```http
Authorization: Bearer <token-opaco-local>
X-Source-System: external_partner
Accept: application/json
Content-Type: application/json
```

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

Solicita reprocessamento de um sync job. O ator precisa ter escrita sobre a
conta vinculada ao job.

Headers:

```http
Authorization: Bearer <token-opaco-local>
X-Source-System: external_partner
Accept: application/json
```

Body: nao possui.

Resposta `202`: operacao aceita com novo `sync_job_id`, operation original e
status `pending`.

Erros especificos: `404` para job inexistente ou invisivel ao ator; `409` ou
erro de estado quando o job nao e reprocessavel.

## Comportamento assincrono e persistencia

Toda escrita voltada ao Graph segue o mesmo fluxo operacional:

1. request HTTP validado;
2. handler/service de aplicacao;
3. persistencia local do evento ou da solicitacao;
4. criacao de `sync_job`;
5. execucao assincrona pelo worker;
6. chamada ao Microsoft Graph quando aplicavel;
7. persistencia em `event_links`, `audit_logs` e, em falha permanente,
   `integration_errors`;
8. atualizacao do `calendar_event_read_models`, quando a operacao altera estado
   local projetavel.

Persistencia esperada por tipo de operacao:

| Operacao | Persistencia principal |
| --- | --- |
| create/update/delete | `calendar_events`, `calendar_event_read_models`, `event_links`, `sync_jobs`, `audit_logs` |
| respond | `sync_jobs`, `audit_logs`, `event_links`, `response_status` no evento e no read model |
| cancel | `sync_jobs`, `audit_logs`, `event_links`, `status=cancelled` |
| forward | `sync_jobs`, `audit_logs`, `event_links`; nao altera `attendees` |
| sync full/incremental/range | `sync_jobs`, `sync_checkpoints`, `calendar_events`, `calendar_event_read_models`, snapshots da conta |

Use `publication`, `publication_diagnostics`, `GET /api/events/{eventId}/telemetry`,
`GET /api/sync-status` ou o painel administrativo para acompanhar a conclusao
das operacoes assincronas.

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
