# Integracao Com O Calendario Global

## Papel do consumidor

O consumidor `calendar_global` e o principal integrador interno da cobertura completa de eventos do Graph nesta fase. Ele cria, atualiza, exclui, responde, cancela, encaminha e consulta eventos canonicos usando a API do microservico, enquanto o microservico traduz esse fluxo para o Microsoft Graph de forma assincrona e rastreavel.

O `calendar_global` nao deve tratar o microservico como proxy bruto do Graph. O contrato de integracao e sempre o contrato canonico da API interna.

## Scopes obrigatorios

O consumidor precisa estar configurado com:

- `events.read`
- `events.write`
- `events.respond`
- `events.cancel`
- `events.forward`
- `sync.read`
- `sync.admin`

## Autenticacao operacional

Direcao alvo:

1. O backend Calendar Global autentica em `POST /api/auth/token` usando credencial local do microservico.
2. O microservico retorna token opaco.
3. O Calendar Global usa `Authorization: Bearer <token_do_microservico>` nas rotas operacionais.

Criar credencial local:

```bash
php artisan auth:service-credentials:create calendar_global --json
```

Login:

```json
{
  "grant_type": "trusted_application",
  "credential_id": "calendar_global-xxxxxxxxxxxxxxxx",
  "client_secret": "__SECRET_EXIBIDO_APENAS_NA_CRIACAO__",
  "source_system": "calendar_global"
}
```

Para acoes de usuario/lider, use `grant_type=trusted_application_user`, com prova Microsoft/Entra do usuario validada pelo microservico. O `client_secret` da integracao nunca deve ir para navegador. As permissoes de lider seguem o mesmo modelo do Home Office e sao derivadas de `calendar_access_profile_id`, nao do `source_system`.

Estado atual validado: o novo desenho nao exige configuracao Microsoft Entra M2M para o Calendar Global. `/api/auth/token` ja emite token local para `trusted_application` e `trusted_application_user`; `GET /api/events`, `GET /api/events/{eventId}`, `GET /api/calendar-view`, `GET /api/sync-status`, escritas principais (`POST/PATCH/DELETE /api/events`), acoes Graph (`respond`, `cancel`, `forward`), `GET /api/events/{eventId}/telemetry` e rotas administrativas `/api/sync*` aceitam esse token local sem depender de Entra M2M. Para `/api/sync*`, use `trusted_application_user` quando houver operador humano; token local tecnico fica bloqueado por padrao.

`X-Source-System=calendar_global` continua obrigatorio como contexto de contrato, mas nao autentica a chamada.

O backend Calendar Global deve armazenar o token opaco retornado pelo microservico em storage seguro server-side, renovar via `POST /api/auth/refresh` antes de `refresh_expires_at` e substituir o token antigo pelo novo. `POST /api/auth/logout` revoga apenas a sessao atual. O `client_secret` local deve ser usado apenas em `POST /api/auth/token`.

As permissoes de lideres/operadores seguem o mesmo modelo do Home Office. O Calendar Global pode criar, atualizar e deletar eventos em calendarios de terceiros quando os grants do microservico permitirem. `source_system=calendar_global` nao reduz nem amplia permissao por si so.

## Fluxo de uso diario

### 1. Criar evento

Use `POST /api/events` com `event_type=personal_event` e `X-Source-System=calendar_global`.

Quando usar: criar reunioes operacionais, eventos compartilhados, agendas globais e convites que precisam existir no Graph.

O que acontece:

- o evento e persistido localmente
- um job assincrono publica no Graph
- o vinculo final pode ser acompanhado por `publication`

### 2. Atualizar evento

Use `PATCH /api/events/{eventId}`.

Quando usar: alterar horario, descricao, participantes, local, reuniao online, recorrencia ou outros campos enriquecidos.

No modelo alvo, o consumidor autenticado pode atualizar eventos conforme grants/permissoes do microservico. O `source_system` do evento continua relevante para semantica funcional e publicacao, mas nao deve ser usado como a fronteira principal de permissao do lider.
Para evitar divergencia entre banco local e Outlook, o PATCH de Calendar Global exige
um `event_link` Microsoft Graph ativo antes de persistir a alteracao. Se a API retornar
erro informando vinculo ausente/deletado, consulte `publication_diagnostics` em
`GET /api/events/{eventId}` e repare ou publique o evento antes de reenviar o PATCH.

### 3. Excluir evento

Use `DELETE /api/events/{eventId}`.

Quando usar: remover um evento do dominio interno e do Graph sem manter o item na listagem ativa.

No modelo alvo, o consumidor autenticado pode excluir eventos conforme grants/permissoes do microservico. O `source_system` do evento continua relevante para semantica funcional e publicacao, mas nao deve ser usado como a fronteira principal de permissao do lider.

### 4. Responder convite

Use `POST /api/events/{eventId}/respond`.

Quando usar: o mailbox do funcionario recebeu um convite e o calendario global precisa responder por ele dentro do fluxo permitido pelo produto.

### 5. Cancelar evento

Use `POST /api/events/{eventId}/cancel`.

Quando usar: a conta vinculada e a organizadora e precisa cancelar a reuniao no Graph.

### 6. Encaminhar evento

Use `POST /api/events/{eventId}/forward`.

Quando usar: reenviar uma reuniao existente a novos destinatarios sem recriar o evento.

### 7. Consultar detalhe

Use `GET /api/events/{eventId}`.

Quando usar: abrir tela de detalhe, inspecionar `publication`, validar `response_status` ou depurar comportamento assincrono.

### 8. Consultar listagem

Use `GET /api/events` ou `GET /api/calendar-view`.

Quando usar: grade de agenda, listagem operacional, tela de filtros ou leitura consolidada do dia.

Se o cliente vai abrir um intervalo que precisa estar atualizado antes da leitura, solicite antes o sync explicito por range:

```http
POST /api/sync/accounts/{calendarAccountId}/range
```

```json
{
  "starts_at": "2026-04-01T00:00:00-03:00",
  "ends_at": "2026-04-30T23:59:59-03:00"
}
```

Depois que o job completar, consulte `GET /api/calendar-view` normalmente. O GET continua lendo somente o banco/read model local e nao chama Microsoft Graph.

## Snapshot organizacional de equipe e setor

Para Calendar Global, `team_code`, `team_name`, `sector_code`, `sector_name`, `organization_resolution_status` e `organization_resolution_source` sao resolvidos automaticamente pelo microservico a partir dos grupos Entra ID do usuario.

Quando a conta e criada/bootstrapada ou quando roda sync full, incremental ou range, o microservico consulta os grupos do usuario no Graph, classifica grupos por regras configuraveis e persiste o snapshot local. As telas e leituras usam somente esse snapshot persistido.

Convencao atual:

- grupos de equipe sao classificados por prefixo como `Equipe `;
- grupos de setor sao classificados por prefixo como `Setor `;
- se nenhum setor for identificado por regra, um unico grupo retornado pelo Graph com `securityEnabled=true` e `mail` valido e inferido como setor;
- `team_code` e `sector_code` sao os IDs estaveis dos grupos Entra ID;
- `team_name` e `sector_name` sao os `displayName` dos grupos;
- multiplas equipes ou multiplos setores, inclusive multiplos candidatos inferidos por atributos do Graph, deixam a conta em `pending/unresolved` para evitar escolha automatica incorreta;
- falha no Graph nao limpa snapshot ja existente.

Para backfill ou reparo operacional, use:

```bash
docker compose exec app php artisan graph:sync-organization-groups
```

Esse comando nao depende de IDs fixos por equipe/setor e usa a mesma resolucao dinamica da rotina automatica.

## Regra pratica sobre `event_type`

`X-Source-System=calendar_global` indica quem chama a API. `event_type` indica a natureza funcional do evento; para eventos comuns do Calendar Global use `personal_event`.

Nao use `calendar_global` nem valores de consumidor como `event_type`; o fluxo do calendario global e definido por `X-Source-System=calendar_global`.

## Como preencher os campos mais importantes

### Horario e timezone

Se a intencao for criar um evento para `09:00` no horario de Sao Paulo, envie o horario com `-03:00` e `timezone=America/Sao_Paulo`.

Exemplo correto:

```json
{
  "starts_at": "2026-04-10T09:00:00-03:00",
  "ends_at": "2026-04-10T10:00:00-03:00",
  "timezone": "America/Sao_Paulo"
}
```

O Microsoft Graph pode devolver `DateTimeTimeZone.timeZone` em formato Windows, por exemplo `E. South America Standard Time`. O microservico normaliza timezones conhecidos para IANA antes de salvar e retornar a leitura canonica; nesse exemplo, o valor salvo/exposto passa a ser `America/Sao_Paulo`.

Durante sync vindo do Graph:

- `dateTime` com offset explicito e tratado como instante absoluto.
- `dateTime` sem offset e interpretado no timezone estruturado do Graph depois da normalizacao Windows/IANA.
- o timezone original recebido do Graph e preservado em metadata tecnica do evento.
- timezone Windows desconhecido nao quebra o sync: o evento usa fallback `UTC`, preserva o timezone original em metadata e registra auditoria `graph_timezone_unmapped`.

Mapeamentos comuns ficam em codigo e podem ser complementados por ambiente via `MICROSOFT_GRAPH_WINDOWS_TIMEZONE_MAP` com JSON objeto, por exemplo:

```env
MICROSOFT_GRAPH_WINDOWS_TIMEZONE_MAP={"Custom Corporate Time":"Europe/Lisbon"}
```

### `location` e `locations`

Use `location` para o local principal. Use `locations` quando a reuniao tiver mais de um local. O primeiro item de `locations` deve espelhar `location`.

### `attendees`

Use a colecao para convidados. Cada item aceita `email`, `name` e `type`.

### `is_online_meeting`, `online_meeting_provider` e `online_meeting`

Use `is_online_meeting` e `online_meeting_provider` na escrita. O campo `online_meeting` e retornado pelo Graph e aparece na leitura canonica, normalmente com `join_url`.

### `recurrence`

Use para serie mestre recorrente. O escopo atual nao expoe uma rota especifica para listar ocorrencias individuais.

### `idempotency_key`

Use uma chave de negocio estavel para evitar duplicacao em `POST /api/events`. Repetir a mesma chave nao faz patch; a API retorna o evento ja existente.

### `external_reference`

Use para correlacao com o identificador do sistema global. Esse valor ajuda a rastrear o evento entre sistemas.

### `metadata`

Use para contexto adicional do consumidor, como origem de tela, ticket ou motivo operacional. Nao use `metadata` para duplicar campos canonicos.

## Guia rapido por rota

### `POST /api/events`

Exemplo base:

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
  "external_reference": "calendar-global-weekly-1",
  "idempotency_key": "calendar-global-weekly-1"
}
```

### `PATCH /api/events/{eventId}`

Exemplo base:

```json
{
  "title": "Reuniao global semanal atualizada",
  "starts_at": "2026-04-10T10:00:00-03:00",
  "ends_at": "2026-04-10T11:00:00-03:00",
  "timezone": "America/Sao_Paulo",
  "attendees": [
    {
      "email": "guest.one@example.com",
      "name": "Guest One",
      "type": "required"
    }
  ]
}
```

Pre-condicao operacional para Calendar Global: o evento precisa ter `event_link`
Microsoft Graph ativo. Eventos ainda pendentes, falhos, orfaos ou com link deletado
devem ser diagnosticados via `publication_diagnostics` antes da atualizacao.

### `GET /api/events/{eventId}`

Use para validar:

- `publication`
- `response_status`
- `organizer`
- `is_organizer`
- `online_meeting`
- `recurrence`

### `POST /api/events/{eventId}/respond`

Exemplo base:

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

### `POST /api/events/{eventId}/cancel`

```json
{
  "comment": "Cancelado por replanejamento."
}
```

### `POST /api/events/{eventId}/forward`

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

### `DELETE /api/events/{eventId}`

Use quando o evento deve sair tanto do dominio interno quanto do Graph.

Para reunioes organizadas pelo Calendar Global com participantes, prefira `POST /api/events/{eventId}/cancel`
quando a intencao for cancelamento com semantica Outlook e notificacao aos participantes.
Se a intencao for exclusao direta/remocao, confirme explicitamente com:

```http
DELETE /api/events/{eventId}?force_delete=true
```

## Como interpretar `publication`

`publication` mostra o estado do vinculo do evento com o Graph:

- `publication=null`: ainda nao ha vinculo conhecido ou o fluxo nao publicou o evento
- `status=linked`: existe vinculo ativo
- `status=updated`: houve atualizacao recente do vinculo

Campos:

- `provider`
- `provider_event_id`
- `status`
- `last_synced_at`

## Como interpretar `response_status`

`response_status` mostra a resposta do mailbox vinculado ao evento.

Valores usuais:

- `accepted`
- `declined`
- `tentativelyAccepted`

Esse campo e especialmente importante depois de `POST /respond` e apos sync incremental vindo do Graph.

## Quando usar sync administrativo

Use `GET /api/sync-status` quando precisar:

- verificar job pendente, concluido ou falho
- acompanhar erro de publicacao
- confirmar reprocessamento

Use `POST /api/sync/accounts/{calendarAccountId}/range` quando a tela de calendario precisar forcar atualizacao de um periodo especifico antes de consultar `calendar-view`. A rota requer `sync.admin` ou permissao operacional equivalente, respeita o rate limit interno do Graph e preserva `event_links`.

Use rotas administrativas de sync apenas quando o problema for operacional. Para o fluxo normal de eventos do dia a dia, `publication` e `GET /api/events/{eventId}` costumam ser suficientes.

### Janela inicial e chamadas ao Graph

Quando uma conta ainda nao possui `checkpoint_token`, o sync usa uma janela inicial configuravel, por padrao:

```text
SYNC_INITIAL_LOOKBACK_DAYS=30
SYNC_INITIAL_LOOKAHEAD_DAYS=30
```

Depois que o checkpoint do Microsoft Graph e salvo, os incrementais seguintes continuam pelo delta token. O client tambem reduz chamadas extras: o GET por ID so e feito quando o item ativo do delta vem incompleto. Itens deletados e itens com dados basicos completos nao fazem hidratacao adicional.

### Recuperar sync travado por rate limit interno

Se um full/incremental/range sync falhar ou ficar preso com `Internal Graph rate limit reached for the current minute window`, use:

```http
POST /api/sync/accounts/{calendarAccountId}/recover
```

Corpo seguro padrao:

```json
{
  "clear_rate_limit": true,
  "fail_active_jobs": true,
  "min_age_seconds": 300
}
```

Essa rota requer `sync.admin`, nao chama Microsoft Graph e nao remove eventos, checkpoints ou `event_links`. Ela limpa a janela recente do rate limit interno e marca como `failed` apenas jobs ativos de `sync_full_account` ou `sync_incremental_account` que ja estejam antigos. Para encerrar jobs ativos mesmo recentes, envie `"force": true`.

Depois da recuperacao, solicite novamente:

```http
POST /api/sync/accounts/{calendarAccountId}/full
```

ou:

```http
POST /api/sync/accounts/{calendarAccountId}/incremental
```

## O que nao fazer

- nao enviar `calendar_global` como `event_type`
- nao usar a mesma `idempotency_key` esperando comportamento de patch
- nao depender de leitura online do Graph para montar a tela principal
- nao expor token real em prints ou scripts versionados

## Referencias oficiais para o time consumidor

- `docs/deploy/integrations/calendar-global-events.md`
- `docs/deploy/api-guide.md`
- `docs/deploy/testing/calendar-global-manual-testing.md`
- `docs/deploy/openapi.yaml`
