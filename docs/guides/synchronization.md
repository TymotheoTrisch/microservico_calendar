# Sincronizacao

## Timezone operacional

Timestamps operacionais de sincronizacao sao persistidos como `timestamp with time zone` e tratados como instantes UTC. Respostas de API para jobs, checkpoints, status de conta, recover e health devem serializar esses campos em ISO8601 UTC com sufixo `Z`.

Essa regra nao altera a semantica funcional dos eventos de calendario. `calendar_events.starts_at`, `calendar_events.ends_at`, `calendar_events.timezone`, recorrencia e payload Microsoft Graph continuam preservando o timezone e a interpretacao do evento.

O frontend administrativo converte timestamps operacionais para `VITE_ADMIN_DISPLAY_TIMEZONE`, com padrao `America/Sao_Paulo`.

Em ambientes PostgreSQL, configure `DB_TIMEZONE=America/Sao_Paulo` quando `APP_TIMEZONE` tambem estiver em `America/Sao_Paulo`. Isso evita gravar timestamps operacionais como wall-clock local interpretado como UTC pelo banco. O comando `ops:normalize-operational-timezones` e um reparo one-shot para bases que ja foram gravadas dessa forma; ele exclui tabelas de eventos e, apos aplicado, registra marcador em `audit_logs` para bloquear repeticao acidental.

## Resposta objetiva

O sync incremental do sistema atual e hibrido:

- automatico para a recorrencia normal
- manual por API para operacao administrativa

## Diagnostico real da implementacao

### Quem dispara o incremental recorrente

O proprio microservico, via scheduler interno do Laravel.

### Onde isso esta definido

- comando e agendamento: [routes/console.php](/routes/console.php)
- cron configuravel: [config/services.php](/config/services.php)
- processo operacional do scheduler: [docker-compose.yml](/docker-compose.yml)

### Frequencia atual

O cron vem de `services.sync.incremental_schedule_cron` e o default do projeto e:

```text
*/5 * * * *
```

Ou seja, a cada 5 minutos por padrao.

### Como o fluxo automatico acontece

1. O scheduler executa `sync:incremental-all`.
2. O comando chama `SyncAdministrationService::requestIncrementalSyncForAll('external_partner')`.
3. O servico percorre contas com `sync_enabled=true`.
4. Para cada conta, cria ou reutiliza job incremental.
5. O job vai para a fila `sync`.
6. O worker executa `CalendarAccountGraphSyncExecutionService`.
7. O servico consulta o Graph, aplica a politica de autoridade e atualiza checkpoint e read model.

### Onde existe disparo manual

Rotas administrativas:

- `DELETE /api/sync/accounts/{calendarAccountId}`
- `POST /api/sync/accounts/{calendarAccountId}/full`
- `POST /api/sync/accounts/{calendarAccountId}/incremental`
- `POST /api/sync/accounts/{calendarAccountId}/range`
- `POST /api/sync/accounts/{calendarAccountId}/recover`
- `POST /api/sync/jobs/{syncJobId}/reprocess`

Essas rotas sao operacionais, usam token local emitido por `/api/auth/token` e aceitam qualquer consumer ativo cadastrado com escopo `sync.admin`, operacao `sync.*` correspondente e grant sobre a `calendar_account` alvo. Em `trusted_application_user`, o ator tambem precisa ter escrita sobre a conta. JWT Entra M2M de consumidor nao e aceito nas rotas operacionais.

### Cadastro de Conta Outlook

Contas Outlook novas devem ser cadastradas explicitamente antes de qualquer sync ou escrita de eventos. Use:

- `POST /api/calendar-accounts`

Body:

```json
{
  "owner_email": "diego.machado@secullum.com.br",
  "sync_enabled": true,
  "panel_access_enabled": true,
  "calendar_access_profile": "global_read_write",
  "panel_access_notes": "observacao opcional"
}
```

A rota valida a conta na Microsoft/organizacao, persiste o cadastro e enfileira um sync full inicial. Se a conta ja existir, retorna `409 CALENDAR_ACCOUNT_ALREADY_EXISTS`.

Use `calendar_access_profile` com o codigo vigente do perfil. Os codigos padrao atuais sao:

| `calendar_access_profile` | Significado |
| --- | --- |
| `own_read_only` | propria conta: somente leitura |
| `own_read_write` | propria conta: leitura e escrita |
| `own_write_team_sector_read` | propria escrita + equipe/setor leitura |
| `own_write_team_sector_write` | propria/equipe/setor: leitura e escrita |
| `own_write_team_read` | propria escrita + equipe leitura |
| `global_read_write` | todos os calendarios: leitura e escrita |

Esses codigos podem ser alterados na tela de Perfis de calendario. Integracoes externas devem enviar o codigo vigente retornado pela Admin API, nao um valor fixo antigo.

Esses codigos podem ser alterados na tela de Perfis de calendario. Integracoes externas devem buscar/usar o codigo vigente retornado pela Admin API, nao um valor fixo antigo.

Para alterar um cadastro ja existente pela integracao externa, use:

- `PATCH /api/calendar-accounts/{id}`

Body:

```json
{
  "sync_enabled": true,
  "panel_access_enabled": true,
  "calendar_access_profile": "global_read_write",
  "panel_access_notes": "observacao opcional"
}
```

Nao use `PATCH /api/admin/calendar-accounts/{id}` fora do painel administrativo. A rota `/api/admin/*` segue contrato e autorizacao do painel; a rota `/api/calendar-accounts/{id}` segue contrato operacional para sistemas externos.

### Sync manual

As rotas de sync nao criam cadastro e nao alteram governanca/perfil da Conta Outlook:

- `POST /api/sync/accounts/{calendarAccountId}/full`
- `POST /api/sync/accounts/{calendarAccountId}/incremental`
- `POST /api/sync/accounts/{calendarAccountId}/range`

`{calendarAccountId}` pode ser UUID interno ou `owner_email` URL-encoded de uma conta ja cadastrada. Se a conta nao existir, retorna `404 CALENDAR_ACCOUNT_NOT_REGISTERED`.

Exemplo:

```http
POST /api/sync/accounts/diego.machado%40secullum.com.br/full
X-Source-System: external_partner
Authorization: Bearer <token-opaco-local>
```

Erros comuns:

- `404 CALENDAR_ACCOUNT_NOT_REGISTERED`: conta nao cadastrada no microservico.
- `403 FORBIDDEN`: o token/ator nao tem permissao para executar `sync.full`, `sync.incremental` ou `sync.range` sobre a conta alvo.

Para `trusted_application_user`, `sync.full` e os demais syncs administrativos sao tratados como operacao de escrita. O usuario representado pelo token precisa ter acesso de escrita sobre a conta alvo:

- propria conta, se o perfil permite escrita propria;
- mesma equipe, se o perfil permite escrita de equipe e ambas as contas possuem o mesmo `team_code`;
- mesmo setor, se o perfil permite escrita de setor e ambas as contas possuem o mesmo `sector_code`;
- todos os calendarios, somente se o perfil permite escrita global.

Se a conta alvo estiver sem `team_code` e `sector_code`, um usuario diferente dela nao tera acesso por equipe/setor; nesse caso a chamada retorna `403 FORBIDDEN`.

## Conclusao objetiva

- modo atual: hibrido
- mecanismo principal: scheduler interno + fila Redis
- frequencia padrao: 5 minutos
- dependencia de chamada externa para recorrencia normal: nao
- dependencia operacional de infraestrutura local: sim, `scheduler`, `worker` e `redis`

## Full sync x incremental sync

### Full sync

Objetivo:

- carga inicial ou recarga completa da conta

Caracteristicas:

- quando nao ha checkpoint, considera janela inicial configurada por `SYNC_INITIAL_LOOKBACK_DAYS` e `SYNC_INITIAL_LOOKAHEAD_DAYS`
- ignora o checkpoint atual e reconstrui o estado da conta dentro da janela de sync

Quando usar:

- onboarding de agenda
- recuperacao apos desvio local
- correcao operacional controlada

### Incremental sync

Objetivo:

- manutencao recorrente do dia a dia

Caracteristicas:

- reutiliza `checkpoint_token` quando existir
- busca apenas mudancas delta desde o ultimo ponto conhecido
- quando nao ha checkpoint, tambem usa a janela inicial configurada por `SYNC_INITIAL_LOOKBACK_DAYS` e `SYNC_INITIAL_LOOKAHEAD_DAYS`
- se o Microsoft Graph retornar `410 Gone` com `SyncStateNotFound` ou token delta invalido, o erro e classificado como `GRAPH_DELTA_TOKEN_EXPIRED`; o checkpoint local e invalidado, a conta fica `requires_resync=true`/`checkpoint_status=expired` e o proximo incremental da conta e convertido em full sync seguro
- e o modo padrao da rotina automatica

Quando usar:

- operacao normal
- manutencao de contas ja onboarding

## Checkpoints

O progresso por conta fica em `sync_checkpoints`.

Uso pratico:

- evitar full sync desnecessario
- reduzir trafego com o Graph
- permitir retomada incremental

### Range sync explicito

Objetivo:

- sincronizar um intervalo solicitado pelo cliente antes de abrir uma grade de calendario
- manter `GET /api/calendar-view` rapido e sem efeito colateral
- reparar eventos incompletos dentro do range usando a hidratacao seletiva por GET quando necessario

Endpoint:

```http
POST /api/sync/accounts/{calendarAccountId}/range
```

Corpo:

```json
{
  "starts_at": "2026-04-01T00:00:00-03:00",
  "ends_at": "2026-04-30T23:59:59-03:00"
}
```

Esse job usa `calendarView` do Microsoft Graph para o intervalo informado, atualiza `calendar_events` e `calendar_event_read_models`, preserva `event_links.provider_event_id` e nao avanca o checkpoint delta da conta. O consumidor deve chamar o range sync de forma explicita e depois consultar `GET /api/calendar-view` para ler o estado local.

Campos de interesse:

- `provider`
- `checkpoint_key`
- `checkpoint_token`
- `synced_at`

Durante uma rodada paginada, o servico salva checkpoint parcial com o `nextLink` apos cada pagina processada. Se o Graph ou o limitador interno falhar depois disso, a proxima tentativa pode continuar do ponto salvo em vez de recomecar desde a primeira pagina.

Checkpoint expirado nao deve ser reprocessado com o mesmo delta token. A recuperacao operacional correta e full sync controlado para gerar novo deltaLink, sem apagar `event_links` validos nem recriar eventos publicados.

## Janela inicial de delta

Para contas sem `checkpoint_token`, o sync nao deve tentar carregar historico ilimitado. A janela padrao e:

```text
SYNC_INITIAL_LOOKBACK_DAYS=30
SYNC_INITIAL_LOOKAHEAD_DAYS=30
```

Isso significa 30 dias para tras e 30 dias para frente na primeira carga delta/full da conta. Depois que um `deltaLink` e salvo, os syncs seguintes usam o checkpoint do Microsoft Graph.

`SYNC_FULL_LOOKBACK_DAYS` fica reservado para compatibilidade/configuracao historica, mas o fluxo delta por conta usa a janela inicial separada acima.

## Read model e sync

O sync nao atualiza apenas `calendar_events`. Ele tambem projeta o estado em `calendar_event_read_models`, que e a base das consultas de tela.

Consequencia pratica:

- a tela do Calendario Global nao precisa chamar Graph
- a tela depende do sucesso do sync e do estado do read model

## Diagnostico por evento

As respostas de evento incluem `publication_diagnostics`, uma telemetria local consolidada para entender o estado Graph sem consultar o Microsoft Graph em leitura.

Runbook detalhado:

- [publication-diagnostics.md](publication-diagnostics.md)

Origem dos dados:

- `event_links`: tem precedencia e define `linked`, `updated` ou `deleted`
- `sync_jobs`: usado quando nao ha link, via `payload.event_id` ou `payload.calendar_event_id`
- `integration_errors`: complementa erro e `retryable`

Estados:

- `linked` ou `updated`: existe link ativo com `event_links.provider_event_id`
- `deleted`: o link Graph foi marcado como deletado
- `pending` ou `processing`: ultimo job ainda nao terminou
- `failed`: ultimo job falhou sem erro retryable
- `retrying`: ultimo job falhou com erro retryable
- `inconsistent`: ha job `completed`, mas nao existe `event_link`
- `not_applicable`: nao ha telemetria Graph aplicavel; para External Partner sem link nem job, vem com flag `orphan`

Esse bloco e exposto em `GET /api/events/{id}`, `GET /api/events` e `GET /api/calendar-view`. Ele nao expoe payload bruto do Graph, tokens, assinaturas ou stack trace; mensagens de erro sao sanitizadas.

## Mecanismos de protecao ja existentes

### `withoutOverlapping()` no scheduler

Evita disparo concorrente da rotina recorrente.

### Dedupe de job ativo

`SyncAdministrationService` reutiliza job ativo do mesmo tipo para a mesma conta quando aplicavel.

### Lock por conta e modo

`CalendarAccountGraphSyncExecutionService` usa `Cache::lock()` para impedir execucoes simultaneas do mesmo modo para a mesma conta.

### Rate limit interno do Graph

Cada chamada ao Microsoft Graph passa por `GraphRateLimitGuard`. O limite padrao e:

```text
MICROSOFT_GRAPH_RATE_LIMIT_PER_MINUTE=60
```

O bucket e por minuto, por `source_system` e por identificador da conta Graph (`provider_account_id` ou `owner_email`). Portanto, nao e global do tenant inteiro: uma conta com carga inicial grande pode atingir o limite dela sem bloquear outras contas.

Quando `GRAPH_RATE_LIMITED` aparecer com a mensagem `Internal Graph rate limit reached for the current minute window.`, o bloqueio veio do microservico antes da chamada real ao Graph. A recuperacao operacional pode ser feita por:

```http
POST /api/sync/accounts/{calendarAccountId}/recover
```

Recover limpa estado operacional local, rate limit e jobs ativos stale. Ele nao chama Microsoft Graph, nao recria eventos, nao apaga vinculos validos e nao substitui full sync quando o delta token expirou.

Depois solicite novamente `/incremental` ou `/full`.

## Otimizacao de hidratacao do delta

O client Graph solicita `$select` no delta com os campos usados pelo dominio (`subject`, `body`, `start`, `end`, `attendees`, `organizer`, `location`, `locations`, `onlineMeeting`, `recurrence`, `webLink`, `changeKey`, entre outros).

O GET adicional por ID agora e excecao:

- nao ocorre para item deletado;
- nao ocorre quando o delta ja contem os campos criticos esperados;
- ocorre quando o delta ativo vem incompleto, por exemplo sem `subject`, `start`, `end`, `organizer`, `webLink` ou `changeKey`.

O checkpoint e a auditoria registram `pages_processed`, `delta_items_seen`, `hydration_gets` e se a janela inicial foi aplicada.

## Reidratar eventos incompletos ja importados

Se eventos ja salvos aparecem como `External event` ou sem campos principais, rode primeiro em modo seguro:

```bash
php artisan graph:rehydrate-incomplete-events --owner-email=filipe.baldi@secullum.com.br --from=2026-04-28 --to=2026-04-29 --dry-run
```

Se o relatorio mostrar candidatos reparaveis, aplique:

```bash
php artisan graph:rehydrate-incomplete-events --owner-email=filipe.baldi@secullum.com.br --from=2026-04-28 --to=2026-04-29 --apply
```

O comando busca o evento completo por `event_links.provider_event_id`, preserva `event_links`, preserva `external_reference` e reprojeta `calendar_event_read_models`. Se o Graph tambem nao devolver assunto, o evento permanece como `External event` e o metadata registra `graph_payload_limited`.

Quando um evento ja esta completo, mas ha suspeita de divergencia de horario ou
outro campo em relacao ao Outlook, use `--include-complete`. Esse modo consulta
tambem eventos completos vinculados ao Graph e aplica somente diferencas
confirmadas pelo provider:

```bash
php artisan graph:rehydrate-incomplete-events --owner-email=filipe.baldi@secullum.com.br --from=2026-07-08 --to=2026-07-09 --dry-run --include-complete
php artisan graph:rehydrate-incomplete-events --owner-email=filipe.baldi@secullum.com.br --from=2026-07-08 --to=2026-07-09 --apply --include-complete
```

Prefira intervalos pequenos ao usar `--include-complete`, pois cada evento
vinculado exige uma leitura no Graph e participa do rate limit por conta.

## Sincronizar grupos organizacionais do Entra ID

O snapshot organizacional de `calendar_accounts` e resolvido dinamicamente pelo Microsoft Graph a partir dos grupos do proprio usuario. O microservico nao depende mais de IDs fixos de equipe/setor no `.env` e nao precisa de comando manual para a rotina normal.

Quando a resolucao acontece automaticamente:

- cadastro explicito de `calendar_account`, quando nao ha `organization` confiavel no payload;
- sync full;
- sync incremental;
- sync range.

As leituras continuam locais:

- `GET /api/events`
- `GET /api/events/{id}`
- `GET /api/calendar-view`
- `GET /api/sync-status`

Essas rotas nao fazem lookup online no Graph. Elas leem `team_code`, `team_name`, `sector_code`, `sector_name`, `organization_resolution_status` e `organization_resolution_source` ja persistidos em `calendar_accounts`, `calendar_events` e `calendar_event_read_models`.

### Configuracao dinamica

Configure regras de classificacao por prefixo:

```text
ENTRA_ORG_AUTO_RESOLUTION_ENABLED=true
ENTRA_ORG_RESOLUTION_CACHE_SECONDS=3600
ENTRA_ORG_TEAM_GROUP_PREFIXES="Equipe "
ENTRA_ORG_SECTOR_GROUP_PREFIXES="Setor "
```

Ou, quando precisar de regras mais explicitas, use JSON:

```text
ENTRA_ORG_GROUP_CLASSIFICATION_RULES='[{"type":"team","name_prefix":"Equipe "},{"type":"sector","name_prefix":"Setor "}]'
```

Cada regra pode classificar por `name_prefix` ou `name_regex`. O `type` aceito e `team` ou `sector`.
Depois das regras explicitas, se nenhum setor foi classificado, o microservico pode inferir setor quando o Graph retornar exatamente um grupo ainda nao classificado com `securityEnabled=true` e `mail` valido. Esse fallback usa somente atributos retornados pelo Graph, sem IDs ou nomes fixos no `.env` ou no codigo. Se houver mais de um candidato, a conta fica em conflito `pending/unresolved`.

### Fonte Graph usada

Para cada conta envolvida, o microservico consulta os grupos do usuario:

```http
GET /users/{userId}/transitiveMemberOf/microsoft.graph.group?$select=id,displayName,mail,securityEnabled
```

O `userId` usado e `provider_account_id` quando existir; caso contrario, `owner_email`.

### Mapeamento persistido

Para cada grupo classificado:

- `team_code` recebe o `id` do grupo Entra ID de equipe;
- `team_name` recebe o `displayName` do grupo Entra ID de equipe;
- `sector_code` recebe o `id` do grupo Entra ID de setor;
- `sector_name` recebe o `displayName` do grupo Entra ID de setor.

`team_code` e `sector_code` continuam sendo IDs estaveis dos grupos Entra ID, normalizados para lowercase na escrita. Filtros da API tambem normalizam a entrada para preservar consulta case-insensitive sem `LOWER(...)` no SQL.

### Conflitos, pendencias e falhas

Se o usuario estiver em mais de uma equipe classificada, o snapshot fica `pending/unresolved` com conflito registrado nos metadados. O mesmo vale para multiplos setores classificados ou multiplos candidatos inferidos por `securityEnabled=true` e `mail` valido. O microservico nao escolhe automaticamente entre grupos concorrentes.

Se nenhum grupo classificado for encontrado, o snapshot fica `pending/unresolved`.

Se a chamada ao Graph falhar, o snapshot existente da conta nao e limpo automaticamente. A falha e registrada em auditoria/log operacional e o sync de calendario continua, para evitar que um problema de resolucao organizacional bloqueie a importacao de eventos.

### Comando manual de reparo

O comando continua existindo como ferramenta de backfill/reparo operacional, mas agora usa a mesma logica dinamica por usuario:

```bash
php artisan graph:sync-organization-groups
```

Ele varre contas `source_system=external_partner`, consulta os grupos de cada usuario, aplica as regras de classificacao e propaga o snapshot para eventos e read model.

Validacao no Docker:

```bash
docker compose exec app php artisan graph:sync-organization-groups
```

Variaveis legadas como `ENTRA_GROUP_TEAM_A_ID`, `ENTRA_GROUP_TEAM_B_ID`, `ENTRA_GROUP_TEAM_C_ID`, `ENTRA_GROUP_TEAM_D_ID` e `ENTRA_GROUP_SUPPORT_SECTOR_ID` nao sao mais usadas pelo fluxo atual.

### Permissoes Graph

Como o microservico usa client credentials, as permissoes precisam ser **Application permissions** com admin consent. Para a resolucao organizacional dinamica, o app precisa conseguir ler grupos do usuario por `transitiveMemberOf`; veja o detalhamento em [microsoft-graph-permissions.md](../integrations/microsoft-graph-permissions.md).

## Riscos do modelo atual

- se o processo `scheduler` parar, o incremental recorrente deixa de rodar
- se o `worker` parar, jobs acumulam na fila `sync`
- se Redis falhar, fila e locks sao impactados
- consumidores podem interpretar errado e achar que precisam chamar `/api/sync/...` para a base continuar viva

## Recomendacao arquitetural

O modelo ideal para producao, dado o codigo atual, e manter o desenho hibrido:

- scheduler interno como mecanismo oficial da rotina recorrente
- endpoints administrativos para bootstrap, suporte e recuperacao

Justificativa:

- preserva autonomia do microservico
- evita acoplamento com um sistema externo apenas para disparar API periodicamente
- mantem controle operacional explicito para casos especiais

## Ajuste minimo recomendado

Nao e necessario reescrever o mecanismo.

O ajuste correto e operacional e documental:

- tratar `scheduler` como componente obrigatorio de producao
- tratar `worker` como componente obrigatorio de producao
- monitorar atraso da fila `sync`
- monitorar idade do ultimo job concluido
- monitorar `last_synced_at` por conta em `GET /api/sync-status`

## Quando usar sync manual

Use os endpoints administrativos quando:

- uma conta acabou de ser onboarded
- uma conta precisa de recarga completa
- um job falhou e a causa ja foi corrigida
- um operador precisa forcar atualizacao pontual
- uma conta precisa sair da rotina de sync porque o colaborador foi desligado ou a conta era apenas de teste

Nao use sync manual como mecanismo padrao de tela, login ou leitura.

## Quando nao usar sync manual

Nao dispare sync por usuario toda vez que alguem abrir o sistema global.

Esse desenho:

- aumenta trafego
- pressiona fila e provider
- nao melhora leitura consolidada
- rompe a intencao do read model local

## Como validar em ambiente local

### Comando agendado

O scheduler do compose roda:

```text
php artisan schedule:work
```

### Worker de fila

O worker do compose roda:

```text
php artisan queue:work redis --queue=sync,default --sleep=1 --tries=5 --backoff=5
```

### Observacao sobre validacao fora do container

Em shells sem extensao `phpredis`, alguns comandos de introspecao do Laravel podem falhar. Nesses casos, valide:

- `routes/console.php`
- `config/services.php`
- `docker-compose.yml`
- `GET /api/sync-status`

## Runbook rapido

### Conta nova sem eventos

1. chamar `POST /api/calendar-accounts`
2. acompanhar o `full sync` inicial criado pelo cadastro
3. acompanhar `sync-status`
4. depois consultar `calendar-view`

### Conta desatualizada

1. confirmar `last_synced_at`
2. verificar backlog da fila `sync`
3. acionar incremental manual se necessario

### Job falho

1. identificar erro em `sync-status`
2. corrigir causa
3. chamar `reprocess`



docker compose exec app php artisan sync:incremental-all
