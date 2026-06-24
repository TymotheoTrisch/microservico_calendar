# Modelo De Dominio

## Objetivo do modelo

O microservico trabalha com um modelo canonico proprio para desacoplar consumidores internos do Microsoft Graph e permitir regras consistentes de autoridade, idempotencia, sincronizacao e leitura consolidada.

## Modelo generico de evento

O modelo final nao possui tipo funcional de evento. O comportamento de calendario
e expresso por campos canonicos e metadados genericos:

- `source_system`: origem contratual/auditoria do evento, sem funcionar como
  fronteira primaria de permissao.
- `show_as`: disponibilidade exibida/publicada.
- `is_all_day`: define eventos de dia inteiro.
- `title` e `description`: semantica visivel do evento.
- `metadata`: contexto adicional do consumidor.
- `metadata.graph_publication_profile`: perfil de publicacao no Microsoft Graph,
  quando aplicavel.
- `event_links`: vinculo tecnico com o provider externo.
- grants, scopes e operations: autorizacao efetiva.

## Entidades e tabelas principais

### `calendar_accounts`

Representa a agenda sincronizavel de um colaborador.

Campos funcionais importantes:

- `id`
- `owner_email`
- `provider`
- `provider_account_id`
- `provider_calendar_id`
- `sync_enabled`
- `team_code`
- `team_name`
- `sector_code`
- `sector_name`
- `leader_email`
- `organization_resolution_status`
- `organization_resolution_source`

### `calendar_events`

Representa o evento canonico do servico.

Campos importantes:

- `id`
- `calendar_account_id`
- `owner_email`
- `authority`
- `source_system`
- `title`
- `description`
- `starts_at`
- `ends_at`
- `timezone`
- `is_all_day`
- `status`
- `idempotency_key`
- `external_reference`
- `metadata`

### `calendar_event_read_models`

Representa a leitura denormalizada para consulta rapida.

Campos de interesse:

- identificadores do evento
- periodo
- `owner_email`
- `team_code`
- `team_name`
- `sector_code`
- `sector_name`
- `leader_email`
- `organization_resolution_status`
- `source_system`
- `status`

### `event_links`

Relaciona evento interno com item externo no provider.

Uso principal:

- deduplicacao
- rastreamento de vinculo
- update e delete por referencia externa

### `sync_jobs`

Historico de execucao dos jobs de sync e publicacao externa.

Uso principal:

- status operacional
- contadores
- diagnostico
- reprocessamento

### `sync_checkpoints`

Armazena o token de progresso incremental por conta.

Uso principal:

- continuar sync incremental sem reler toda a janela

## Ciclo de vida do evento

### Criacao interna

1. O consumidor interno envia `POST /api/events`.
2. O servico resolve a conta.
3. O evento e persistido localmente.
4. O read model e atualizado.
5. Um job de publicacao pode ser enfileirado.

### Atualizacao interna

1. O consumidor chama `PATCH /api/events/{eventId}`.
2. O servico atualiza o registro canonico.
3. O read model e reprojetado.
4. Se houver publicacao externa aplicavel, um job de update ou delete e enfileirado.

### Remocao interna

1. O consumidor chama `DELETE /api/events/{eventId}`.
2. O evento e soft deleted.
3. O read model marca o registro como retirado.
4. Um job de delete externo pode ser enfileirado.

### Entrada via Graph

1. O sync busca eventos delta do Graph.
2. O servico mapeia o payload Graph para o modelo canonico generico.
3. O evento e persistido e projetado no read model.
4. `event_links` e `sync_checkpoints` sao atualizados.

## Idempotencia

O caminho de escrita interna suporta `idempotency_key` por `source_system`. Se a mesma chave for reenviada, o handler reutiliza o evento existente em vez de criar duplicidade.

## Estado do evento

Os eventos usam status canonico local, com foco em:

- `active`
- `cancelled`

Em delete HTTP, a remocao e soft delete para preservar rastreabilidade e projetar corretamente a exclusao no read model e em jobs externos.

## Modelo organizacional

Os eventos nao resolvem equipe ou setor em tempo de leitura. O snapshot organizacional e definido no write path ou no bootstrap/enriquecimento da conta, depois replicado para os eventos e para o read model.

Isso garante:

- consulta rapida por `team_code`
- consulta rapida por `sector_code`
- ausencia de chamada online ao Graph para leitura organizacional
