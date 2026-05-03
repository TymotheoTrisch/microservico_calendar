# Arquitetura Explicada

## Principio central

O servico segue arquitetura em camadas. Cada camada tem responsabilidade explicita e o fluxo principal do sistema separa tres preocupacoes:

- escrita
- leitura
- sincronizacao

Essa separacao existe para manter seguranca, rastreabilidade, previsibilidade operacional e independencia de leitura em relacao ao Graph.

## Camadas do projeto

### `app/Http`

Borda HTTP do servico.

Responsavel por:

- rotas
- middleware de autenticacao, autorizacao e rate limit
- validacao de entrada
- controllers finos
- resources de resposta

Nao deve conter:

- regra de negocio central
- acesso direto ao Graph
- consulta SQL espalhada

### `app/Application`

Orquestra os casos de uso.

Responsavel por:

- handlers de escrita e leitura
- servicos de administracao de sync
- resolucao de conta
- agendamento de jobs
- DTOs entre camadas

### `app/Domain`

Camada das regras centrais.

Responsavel por:

- entidades
- enums
- politicas de autoridade por tipo de evento
- regras de consistencia do dominio

### `app/Infrastructure`

Detalhes tecnicos.

Responsavel por:

- models Eloquent
- repositorios concretos
- seguranca interna
- persistencia
- cache e locks

### `app/Integrations/MicrosoftGraph`

Camada exclusiva de integracao com a Microsoft.

Responsavel por:

- autenticacao com Graph
- requests ao provider
- mapeamento do contrato externo para DTOs internos
- tratamento de erro externo

### `app/Jobs`

Processamento assincrono.

Responsavel por:

- publicar eventos internos no Graph
- sincronizar eventos do Graph para a base local
- reprocessar falhas

## Fluxo de uma requisicao de escrita

Exemplo: `POST /api/events`

1. O cliente envia a requisicao HTTP com bearer token interno.
2. `AuthenticateInternalRequest` resolve o token e injeta `source_system` e `consumer_scopes`.
3. `AuthorizeInternalScope` valida o scope exigido pela rota.
4. `CreateCalendarEventRequest` valida o payload e monta `CreateCalendarEventInput`.
5. `CreateCalendarEventHandler` resolve a conta por `owner_email` ou `calendar_account_id`.
6. O handler aplica regra de idempotencia, persistencia e politica de autoridade.
7. O evento canonico e salvo em `calendar_events`.
8. O read model e projetado em `calendar_event_read_models`.
9. Se o tipo exigir publicacao externa, um job assincrono e enfileirado.
10. A resposta HTTP retorna o evento canonico persistido.

## Fluxo de leitura

Exemplo: `GET /api/calendar-view`

1. O cliente envia a requisicao com `starts_at` e `ends_at`.
2. O request valida filtros opcionais como `owner_email`, `calendar_account_id`, `team_code` e `sector_code`.
3. Se vier `owner_email`, o `CalendarAccountReferenceResolver` pode bootstrapar a conta localmente.
4. O handler consulta o read model local.
5. A resposta retorna `items` ja prontos para consumo, sem chamar Graph em tempo real.

## Fluxo de sincronizacao

### Recorrente

1. O scheduler Laravel executa `sync:incremental-all`.
2. O comando chama `SyncAdministrationService::requestIncrementalSyncForAll()`.
3. O servico percorre `calendar_accounts` com `sync_enabled=true`.
4. Para cada conta, o servico cria ou reutiliza um `sync_job`.
5. O job `DispatchIncrementalSyncForCalendarAccountJob` vai para a fila `sync`.
6. O worker consome a fila e delega para `CalendarAccountGraphSyncExecutionService`.
7. O servico consulta o Graph via `GraphEventProviderInterface`.
8. O sistema atualiza eventos canonicos, links, checkpoint e read model.

### Manual e administrativo

Os endpoints `/api/sync/...` apenas aceitam a operacao. A execucao continua assincrona na fila `sync`.

## Separacao entre escrita, leitura e sync

### Escrita

- origem: sistemas internos
- persistencia: imediata em PostgreSQL
- side effect externo: assincrono

### Leitura

- origem: API de consulta
- fonte: persistencia local
- objetivo: estabilidade e baixa latencia

### Sync

- origem: scheduler interno ou endpoints admin
- objetivo: reconciliar base local com o provider
- dependencia externa: Graph apenas dentro da camada de integracao

## Contas e identidade

O servico trabalha com dois identificadores de conta:

- `owner_email`: identidade funcional externa do colaborador
- `calendar_account_id`: identificador tecnico interno

Para fluxos de negocio, a entrada preferida e `owner_email`.
Para operacao interna, jobs e referencias tecnicas, `calendar_account_id` continua sendo o identificador estavel.

## Snapshot organizacional

As informacoes organizacionais sao persistidas localmente e usadas em leitura:

- `team_code`
- `team_name`
- `sector_code`
- `sector_name`
- `leader_email`
- `organization_resolution_status`

Esses dados ficam em `calendar_accounts` e sao replicados no read model para evitar join pesado em tempo de consulta.

## Principios operacionais importantes

- O servico nao expoe contratos brutos do Graph.
- Controllers permanecem finos.
- Leitura consolidada nao depende de Graph.
- Jobs sao idempotentes e seguros para retry.
- O scheduler interno cuida do incremental recorrente.

## Historico de implementacao

Os documentos em [docs/architecture](/docs/architecture) continuam como historico de fase, auditoria e trilha de projeto. O documento atual e a explicacao arquitetural de producao.
