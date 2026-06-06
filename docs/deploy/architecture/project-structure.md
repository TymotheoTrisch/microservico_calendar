# Estrutura do Projeto

## Objetivo atual (Fases 1, 2, 3, 4 e 5)

Manter a fundacao tecnica do microservico Laravel, o nucleo canonico de dominio/persistencia, a integracao real com Microsoft Graph para `home_office`, `holiday` e `blackout_period`, e a leitura consolidada local via read model com sync full/incremental.

## Camadas principais

- `app/Http`
  Responsavel pela interface HTTP, middleware, validacao de entrada e controllers de borda.
- `app/Application`
  Define contratos, DTOs e orquestracao de casos de uso.
- `app/Domain`
  Regras centrais puras (entidades e politica de autoridade por tipo de evento).
- `app/Infrastructure`
  Persistencia Eloquent, repositorios concretos, readiness, logging, seguranca e controle tecnico.
- `app/Integrations/MicrosoftGraph`
  Integracao externa real com Auth, Clients, DTOs, Mappers e Exceptions encapsuladas.
- `app/Jobs`
  Processamento assincrono para escrita no provider, sync full/incremental e reprocessamento.
- `app/Support`
  Componentes transversais (contexto de request, erros padronizados e utilitarios).

## Decisoes arquiteturais implementadas

- Aplicacao API-only, sem rotas web e sem frontend acoplado.
- PostgreSQL e Redis definidos como defaults do servico.
- Health checks separados em `live` e `ready`.
- Contexto de request centralizado em middleware proprio (`request_id` e `correlation_id`).
- Autenticacao interna por token de consumidor + autorizacao por escopo.
- Rate limit interno por consumidor/rota com Redis.
- Logs estruturados em JSON com campos minimos de rastreabilidade e sanitizacao de dados sensiveis.
- Modelo canonico interno para `CalendarEvent` com UUID, tipo, autoridade, origem, estado e metadados.
- Integracao Graph encapsulada por contrato (`GraphEventProviderInterface`), sem chamada direta em controllers/handlers.
- Escrita no Graph assincrona via fila para `home_office` e `blackout_period`.
- Full sync inicial + incremental por conta com checkpoint persistido em `sync_checkpoints`.
- Reconciliacao de `holiday` por conta com tres cenarios: somente Graph, somente sistema e ambos (prevalece Graph).
- Read model local denormalizado (`calendar_event_read_models`) para consultas consolidadas.
- Endpoints administrativos de sync protegidos por `operational.auth` em modo dual, escopo `sync.admin` e operacoes `sync.*` explicitas para `calendar_global` e `home_office`.
- Persistencia com tabelas obrigatorias:
  - `calendar_accounts`
  - `calendar_events`
  - `event_links`
  - `sync_jobs`
  - `sync_checkpoints`
  - `audit_logs`
  - `integration_errors`
  - `calendar_event_read_models`

## Evolucao futura recomendada

- tracing distribuido com OpenTelemetry para fluxos de sync e jobs criticos;
- metricas operacionais dedicadas (exportacao para Prometheus/Grafana);
- endurecimento adicional de seguranca (rotacao automatica de tokens e governanca de escopos por consumidor).
