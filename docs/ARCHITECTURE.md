# Arquitetura

Documento central de arquitetura da Calendar Integration Service. Consolida a visao executiva, os componentes, o modelo de dados, a estrutura do codigo e as decisoes tecnicas atuais do microservico.


## Visao empresarial

## Visao Geral

O Calendar Integration Service e um microservico canonico de eventos. Ele nao atua como proxy bruto do Microsoft Graph: consumers falam com a API da plataforma, a aplicacao persiste o estado local e jobs assincronos executam operacoes externas quando necessario.

## Fluxo Macro

```text
Consumer externo / Painel admin
  -> Nginx
  -> Laravel HTTP middleware
  -> Form Request / validacao
  -> Controller
  -> Application handler/service/query
  -> Persistence models / repositories
  -> PostgreSQL
  -> sync_jobs / queue Redis
  -> worker
  -> Microsoft Graph
  -> audit_logs / integration_errors / telemetry / reconciliation
```

Leituras operacionais usam banco local e read models. Chamadas ao Microsoft Graph ficam encapsuladas em services, clients e jobs.

## Stack Tecnica

- Laravel/PHP para API operacional, Admin API, jobs e comandos.
- PostgreSQL para dados canonicos, read models, auditoria, jobs e reconciliacao.
- Redis para cache, rate limit e filas.
- Docker Compose para app, Nginx, PostgreSQL, Redis, worker e scheduler.
- React/Vite para painel administrativo.
- Microsoft Graph SDK/Kiota para provider externo.
- Nginx como entrada HTTP.

## Backend

- `app/Http`: controllers, requests, middleware e resources.
- `app/Application`: handlers, services, queries, DTOs e contracts.
- `app/Domain`: regras e conceitos de dominio quando aplicavel.
- `app/Infrastructure`: persistence, security e integracoes tecnicas.
- `app/Integrations/MicrosoftGraph`: client, mappers, auth e exceptions do provider.
- `app/Jobs`: execucao assincrona de Graph, sync e reprocessamento.
- `routes`: rotas HTTP e comandos console.
- `database/migrations`: schema explicito para banco novo.
- `tests`: unidade, feature e regressao de contrato.

## Frontend Admin

- `frontend/admin/src/api`: clients Axios, normalizacao de erro e chamadas da Admin API.
- `frontend/admin/src/pages`: telas roteaveis.
- `frontend/admin/src/features`: componentes por dominio operacional.
- `frontend/admin/src/shared`: componentes, hooks e formatadores compartilhados.
- `frontend/admin/src/schemas`: validacao Zod de respostas externas.
- `frontend/admin/src/types`: contratos TypeScript.

## Modelo Conceitual

- `source_system`: origem/contexto/auditoria do consumer; nao e fronteira primaria de permissao.
- `show_as`: disponibilidade de calendario.
- `is_all_day`: define se o evento ocupa o dia inteiro.
- `title` e `description`: conteudo canonico do evento.
- `metadata`: contexto adicional do consumer.
- `metadata.graph_publication_profile`: perfil de publicacao no Microsoft Graph quando aplicavel.
- `event_links`: vinculo entre evento canonico e provider externo.
- `sync_jobs`: trilha persistida de operacoes assincronas.
- `audit_logs`: auditoria funcional e de seguranca.
- `integration_errors`: falhas externas sanitizadas.
- `calendar_event_reconciliation_findings`: divergencias detectadas para suporte.

## Jobs

Jobs Graph genericos:

- `graph_event_create`
- `graph_event_update`
- `graph_event_delete`
- `graph_event_respond`
- `graph_event_cancel`
- `graph_event_forward`

Jobs de sincronizacao:

- `sync_full_account`
- `sync_incremental_account`
- `sync_range_account`

O worker principal consome as filas `sync,default`. Reprocessamento deve reutilizar os tipos genericos e manter auditoria.

## Consumers Genericos

Use nomes como `external_partner`, `erp_system`, `hr_system`, `internal_admin` e `microsoft_graph` em exemplos e documentacao. O comportamento do evento deve vir de campos canonicos e permissoes, nao do nome do consumer.


## Visao geral da plataforma

## O que este microservico e

O `Calendar Integration Service` e um hub interno de integracao de calendarios. Ele traduz eventos entre sistemas corporativos e o Microsoft Graph, persiste um modelo canonico proprio e entrega uma leitura consolidada local para consumo rapido e previsivel.

Ele nao deve ser tratado como:

- proxy HTTP do Microsoft Graph
- extensao do sistema de HR System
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

### `hr_system`

Usa o servico para publicar e manter eventos genericos com `source_system=hr_system`, com `owner_email` como chave externa principal do colaborador.

### `external_partner`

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

O consumidor `external_partner` pode solicitar `full sync`, `incremental sync` por conta e `reprocess` de job falho via `/api/sync/...`.

## Modos de uso do sistema

### Modo transacional

Orientado por identidade do colaborador:

- chave principal: `owner_email`
- uso tipico: HR System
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

- Arquitetura detalhada: [Arquitetura](ARCHITECTURE.md)
- Modelo de dominio: [Modelo de dominio](ARCHITECTURE.md#modelo-de-dominio-e-dados)
- Guia da API: [Integracao externa](INTEGRATION_GUIDE.md)
- Sincronizacao: [Funcionalidades tecnicas](FUNCTIONALITIES.md#sincronizacao)


## Arquitetura do sistema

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

Os documentos em [docs/architecture](/docs/architecture) descrevem somente a
arquitetura atual. Historico detalhado de implementacao deve ser consultado no
Git e nos pull requests.


## Modelo de dominio e dados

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


## Estrutura do projeto

## Objetivo atual

Manter a fundacao tecnica do microservico Laravel, o nucleo canonico de dominio/persistencia, a integracao real com Microsoft Graph por eventos genericos, e a leitura consolidada local via read model com sync full/incremental.

## Camadas principais

- `app/Http`
  Responsavel pela interface HTTP, middleware, validacao de entrada e controllers de borda.
- `app/Application`
  Define contratos, DTOs e orquestracao de casos de uso.
- `app/Domain`
  Regras centrais puras, entidades e invariantes do modelo canonico.
- `app/Infrastructure`
  Persistencia Eloquent, repositorios concretos, readiness, logging, seguranca e controle tecnico.
- `app/Integrations/MicrosoftGraph`
  Integracao externa real com Auth, Clients, DTOs, Mappers e Exceptions encapsuladas.
- `app/Jobs`
  Processamento assincrono para escrita no provider, sync full/incremental e reprocessamento.
- `app/Support`
  Componentes transversais (contexto de request, erros padronizados e utilitarios).

## Decisoes arquiteturais implementadas

- Backend API-only, com painel administrativo React separado em `frontend/admin`.
- PostgreSQL e Redis definidos como defaults do servico.
- Health checks separados em `live` e `ready`.
- Contexto de request centralizado em middleware proprio (`request_id` e `correlation_id`).
- Autenticacao operacional por token opaco local + autorizacao por perfil,
  scope, operation e grant.
- Rate limit interno por consumidor/rota com Redis.
- Logs estruturados em JSON com campos minimos de rastreabilidade e sanitizacao de dados sensiveis.
- Modelo canonico interno para `CalendarEvent` com UUID, autoridade, origem, estado e metadados.
- Integracao Graph encapsulada por contrato (`GraphEventProviderInterface`), sem chamada direta em controllers/handlers.
- Escrita no Graph assincrona via fila usando perfil generico de publicacao.
- Full sync inicial + incremental por conta com checkpoint persistido em `sync_checkpoints`.
- Reconciliacao por conta baseada em eventos canonicos, links de provider e jobs de sync.
- Read model local denormalizado (`calendar_event_read_models`) para consultas consolidadas.
- Endpoints administrativos de sync protegidos por `operational.auth`, escopo
  `sync.admin` e operacoes `sync.*` explicitas para `external_partner` e
  `hr_system`.
- Persistencia com tabelas obrigatorias:
  - `calendar_accounts`
  - `calendar_events`
  - `event_links`
  - `sync_jobs`
  - `sync_checkpoints`
  - `audit_logs`
  - `integration_errors`
  - `calendar_event_read_models`

## Frontend administrativo

- `frontend/admin/src/api`: clients HTTP e validacao dos contratos recebidos.
- `frontend/admin/src/auth`: sessao administrativa, MSAL e permissoes.
- `frontend/admin/src/pages`: telas roteaveis.
- `frontend/admin/src/features`: componentes de dominio reutilizados pelas telas.
- `frontend/admin/src/shared`: componentes, formatadores e utilitarios comuns.

Trabalho futuro fica centralizado em este documento consolidado e os pull requests.
