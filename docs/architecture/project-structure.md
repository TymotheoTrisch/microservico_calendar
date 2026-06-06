# Estrutura do Projeto

## Objetivo atual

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

- Backend API-only, com painel administrativo React separado em `frontend/admin`.
- PostgreSQL e Redis definidos como defaults do servico.
- Health checks separados em `live` e `ready`.
- Contexto de request centralizado em middleware proprio (`request_id` e `correlation_id`).
- Autenticacao operacional por token opaco local + autorizacao por perfil,
  scope, operation e grant.
- Rate limit interno por consumidor/rota com Redis.
- Logs estruturados em JSON com campos minimos de rastreabilidade e sanitizacao de dados sensiveis.
- Modelo canonico interno para `CalendarEvent` com UUID, tipo, autoridade, origem, estado e metadados.
- Integracao Graph encapsulada por contrato (`GraphEventProviderInterface`), sem chamada direta em controllers/handlers.
- Escrita no Graph assincrona via fila para `home_office` e `blackout_period`.
- Full sync inicial + incremental por conta com checkpoint persistido em `sync_checkpoints`.
- Reconciliacao de `holiday` por conta com tres cenarios: somente Graph, somente sistema e ambos (prevalece Graph).
- Read model local denormalizado (`calendar_event_read_models`) para consultas consolidadas.
- Endpoints administrativos de sync protegidos por `operational.auth`, escopo
  `sync.admin` e operacoes `sync.*` explicitas para `calendar_global` e
  `home_office`.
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

Trabalho futuro fica centralizado em `docs/BACKLOG.md`.
