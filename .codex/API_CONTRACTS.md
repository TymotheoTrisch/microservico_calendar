# API Contracts

Este arquivo preserva o contexto historico de contratos. A regra oficial atual esta em `api-contract-guidelines.md`.

## Superficies de contrato

Existem duas superficies principais:

- **Public Integration API**: contratos existentes para integracao com sistemas consumidores.
- **Admin Internal API**: contratos novos ou futuros em `/api/admin/*`, usados pelo painel administrativo interno.

## Public Integration API

A API publica deve preservar compatibilidade sempre que possivel. Mudancas que quebrem contrato exigem decisao explicita, atualizacao de OpenAPI, documentacao e testes.

Rotas publicas relevantes incluem:

- `POST /api/events`
- `PATCH /api/events/{id}`
- `DELETE /api/events/{id}`
- `GET /api/events`
- `GET /api/events/{id}`
- `GET /api/calendar-view`
- `POST /api/events/{id}/respond`
- `POST /api/events/{id}/cancel`
- `POST /api/events/{id}/forward`
- `POST /api/sync/accounts/{id}/range`

## Admin Internal API

Novos contratos admin devem:

- usar prefixo `/api/admin/*`;
- exigir autenticacao admin;
- exigir permissao explicita;
- retornar `meta.request_id`;
- usar codigos de erro administrativos;
- registrar auditoria para acoes sensiveis;
- nunca expor tokens, secrets ou payload bruto sensivel.

## OpenAPI e tipos

`docs/deploy/openapi.yaml` e a fonte do contrato publicado.

Para frontend admin, o fluxo oficial e:

`OpenAPI -> schema.ts -> api client -> hooks -> features`.

Nenhum endpoint usado pelo frontend admin deve depender de tipos manuais divergentes do OpenAPI.
