# Backend Folder Organization

## Objetivo

Manter separacao clara entre API publica, Admin API, dominio, aplicacao e infraestrutura.

## Estrutura atual relevante

```text
routes/api.php
app/Http/
app/Application/
app/Domain/
app/Integrations/MicrosoftGraph/
app/Infrastructure/
database/migrations/
```

## Estrutura admin oficial

```text
app/Http/Controllers/Admin/
app/Application/Admin/
app/Domain/Admin/
app/Infrastructure/Admin/
```

## `routes/api.php`

Responsabilidades:

- registrar rotas publicas existentes;
- registrar grupo `/api/admin/*` quando implementado;
- aplicar middleware adequado por superficie;
- nao misturar autorizacao publica e admin.

## `app/Http/Controllers/Admin/`

Controllers admin.

Devem:

- receber requests;
- validar entrada;
- acionar services;
- retornar response padronizada;
- expor `meta.request_id`;
- nao executar regra de negocio complexa.

## `app/Application/Admin/`

Casos de uso administrativos.

Subpastas sugeridas:

```text
Dashboard/
Health/
Events/
GraphAccounts/
Sync/
Jobs/
Audit/
Auth/
```

Cada modulo pode conter:

- `Queries/`;
- `Actions/`;
- `DTO/`;
- `Mappers/`.

## `app/Domain/Admin/`

Regras puras de autorizacao e operacao admin.

Conteudo esperado:

- policies;
- permission value objects;
- decision objects;
- regras de bloqueio operacional.

## `app/Infrastructure/Admin/`

Persistencia, adapters e consultas otimizadas para Admin API.

Conteudo esperado:

- repositories;
- read query builders;
- audit persistence;
- health dependency checks;
- job inspection repositories.

## `app/Integrations/MicrosoftGraph/`

Integracao externa com Graph.

Admin API nao deve chamar Graph diretamente em listagens por padrao. Deve usar estado persistido. Acoes operacionais devem criar job quando forem demoradas, falhaveis ou auditaveis.

## `database/migrations/`

Nao alterar migrations sem necessidade forte. Para governanca admin, preferir primeiro mapear o que ja existe. Quando uma nova tabela for necessaria, documentar motivo, contrato, backfill e impacto operacional.

## Naming

- Controllers: `*Controller`.
- Query services: `*QueryService`.
- Action services: `*ActionService`.
- Policies: `*Policy`.
- Repositories: `*Repository`.
- DTOs: nomes explicitos do caso de uso.

## Regra de evolucao

Se uma classe admin precisar conhecer detalhe publico interno, criar adaptador/query service em Admin em vez de acoplar controller admin ao fluxo publico.
