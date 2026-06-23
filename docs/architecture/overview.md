# Visao Geral Do Sistema

## O que este microservico e

O `Calendar Integration Service` e um hub interno de integracao de calendarios. Ele traduz eventos entre sistemas corporativos e o Microsoft Graph, persiste um modelo canonico proprio e entrega uma leitura consolidada local para consumo rapido e previsivel.

Ele nao deve ser tratado como:

- proxy HTTP do Microsoft Graph
- extensao do sistema de Home Office
- camada de tela do Calendario Global

Ele deve ser tratado como:

- servico de integracao orientado a dominio
- fonte local de leitura consolidada
- mecanismo operacional de sincronizacao entre dominio interno e provider externo

## Problema que o servico resolve

Sem este microservico, cada sistema consumidor teria que:

- conhecer o contrato do Graph
- lidar com autenticacao externa, retry, rate limit e paginacao
- manter regra propria de idempotencia
- consultar calendarios externos em tempo real para montar tela
- reconciliar eventos internos e externos sem um modelo comum

O servico centraliza essa complexidade em um ponto unico e testavel.

## Quem consome

### `home_office`

Usa o servico para publicar e manter eventos genericos com `source_system=home_office`, com `owner_email` como chave externa principal do colaborador.

### `calendar_global`

Usa o servico para leitura consolidada local, visoes por colaborador, por equipe e por setor, alem de operacoes administrativas de sincronizacao.

### Outros consumidores futuros

Novos sistemas podem integrar via HTTP/JSON, desde que usem autenticacao interna, scopes corretos e respeitem o modelo canonico do servico.

## Fluxos principais

### 1. Escrita interna

Um sistema interno chama `POST /api/events`, `PATCH /api/events/{eventId}` ou `DELETE /api/events/{eventId}`. O servico valida o payload, persiste o evento canonico, atualiza o read model e agenda jobs assincronos quando houver publicacao no Graph.

### 2. Leitura consolidada

Uma aplicacao cliente chama `GET /api/events` ou `GET /api/calendar-view`. O servico consulta apenas a persistencia local, sem depender de chamada online ao Graph.

### 3. Sincronizacao Graph -> local

O scheduler interno executa `sync:incremental-all` em lote. Esse comando enfileira jobs de sync incremental para contas com `sync_enabled=true`. Os workers consomem a fila `sync`, consultam o Graph via camada dedicada e atualizam `calendar_events`, `event_links`, `sync_checkpoints` e `calendar_event_read_models`.

### 4. Operacao administrativa

O consumidor `calendar_global` pode solicitar `full sync`, `incremental sync` por conta e `reprocess` de job falho via `/api/sync/...`.

## Modos de uso do sistema

### Modo transacional

Orientado por identidade do colaborador:

- chave principal: `owner_email`
- uso tipico: Home Office
- objetivo: criar, atualizar, remover e sincronizar eventos de uma conta especifica

### Modo organizacional

Orientado por recorte local de leitura:

- filtros principais: `team_code`, `sector_code`
- uso tipico: Calendario Global
- objetivo: montar telas e consultas consolidadas sem iterar conta por conta nem chamar Graph em runtime

## Componentes de dados mais importantes

- `calendar_accounts`: contas sincronizadas e snapshot organizacional da conta
- `calendar_events`: modelo canonico dos eventos
- `calendar_event_read_models`: leitura denormalizada para consulta
- `event_links`: vinculo entre evento interno e item externo no provider
- `sync_jobs`: historico de execucao de sync e jobs de publicacao
- `sync_checkpoints`: progresso incremental por conta
- `audit_logs`: trilha operacional e de seguranca
- `integration_errors`: registro de falhas externas relevantes

## Leitura recomendada depois desta

- Arquitetura detalhada: [architecture.md](/docs/architecture/system.md)
- Modelo de dominio: [domain-model.md](/docs/architecture/domain-model.md)
- Guia da API: [api-guide.md](/docs/guides/api.md)
- Sincronizacao: [synchronization.md](/docs/guides/synchronization.md)
