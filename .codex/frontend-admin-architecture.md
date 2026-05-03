# Frontend Admin Architecture

## Objetivo

O Frontend Admin Panel e uma aplicacao administrativa interna para operacao, observabilidade, auditoria, suporte e diagnostico da Calendar Platform Enterprise.

Ele nao e uma landing page e nao e um widget externo.

## Stack oficial

- React
- TypeScript
- Vite
- TanStack Query
- Zod
- React Router
- Tailwind CSS
- shadcn/ui
- Recharts
- Axios ou fetch wrapper tipado

## Principios

- Fortemente tipado.
- Modular.
- Orientado por features.
- Sem acoplamento direto entre telas.
- Contratos derivados de OpenAPI.
- UX corporativa densa, clara e operacional.
- Dados sensiveis mascarados por padrao.
- Permissao no frontend e apenas camada de UX; backend decide seguranca.

## Fluxo de dados

```text
OpenAPI
  -> generated schema.ts
  -> typed API client
  -> TanStack Query hooks
  -> feature modules
  -> pages/layouts/widgets
```

## Server state

TanStack Query deve gerenciar:

- cache de dashboards;
- listas paginadas;
- detalhes de evento;
- jobs;
- audit logs;
- mutations de retry/reprocessamento;
- invalidacao apos acoes operacionais.

## Validacao

Zod deve ser usado para:

- validar configuracoes locais quando necessario;
- refinar schemas em formularios;
- proteger payloads externos nao tipados.

Tipos principais devem vir do OpenAPI.

## Rotas

React Router deve separar:

- login;
- dashboard;
- health;
- events;
- graph accounts;
- sync;
- jobs;
- audit logs;
- settings futuras.

## UI

Tailwind CSS e shadcn/ui devem compor uma interface:

- sobria;
- corporativa;
- orientada a tabelas, filtros, paineis e diagnostico;
- sem hero marketing;
- com informacao escaneavel;
- com estados vazios, loading, erro e permissao negada.

## Visualizacao

Recharts deve ser usado para metricas operacionais:

- jobs por status;
- falhas por tipo;
- latencia ou tempo em fila;
- contas com erro;
- eventos com diagnostico pendente/falho.

## Seguranca no frontend

- Nunca exibir token bruto.
- Mascarar emails quando a permissao exigir.
- Nao registrar payload sensivel no console.
- Tratar `403` como falta de permissao, nao erro generico.
- Preservar `request_id` em mensagens de erro para suporte.

## Nao objetivos

- Nao adicionar participantes via `/forward`.
- Nao chamar Public Integration API diretamente se houver Admin API equivalente.
- Nao duplicar regra de negocio como fonte de verdade.
