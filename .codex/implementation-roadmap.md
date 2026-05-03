# Implementation Roadmap

## Fase 1 - Painel administrativo operacional

Objetivo:

Construir a base interna de operacao e suporte.

Entregas:

- Admin auth inicial;
- Admin API base em `/api/admin/*`;
- dashboard operacional;
- health monitor;
- event inspection;
- graph accounts;
- sync status;
- jobs monitor;
- retry actions;
- audit logs;
- Frontend Admin Panel React/TypeScript.

Criterios de saida:

- usuario admin autenticado acessa painel;
- permissoes aplicadas no backend;
- acoes sensiveis auditadas;
- jobs e diagnostics visiveis;
- OpenAPI gera tipos para frontend;
- sem exposicao de secrets.

## Fase 2 - Acoes administrativas avancadas

Objetivo:

Expandir capacidade operacional controlada.

Possiveis entregas:

- reprocessamento por evento;
- reconciliacao local/Graph;
- pausar/retomar sync por conta;
- manutencao assistida de event links;
- export de diagnosticos;
- runbooks integrados ao painel.

Criterios:

- todas as acoes com permissao granular;
- auditoria before/after;
- jobs correlacionados;
- protecoes contra operacao destrutiva acidental.

## Fase 3 - Gestao de consumers/tokens

Objetivo:

Administrar consumidores da Public Integration API.

Possiveis entregas:

- listar consumers;
- criar/revogar tokens;
- rotacionar secrets;
- escopos por consumer;
- rate limit por consumer;
- auditoria de uso.

Criterios:

- secrets nunca retornam brutos apos criacao;
- rotacao segura;
- trilha de auditoria completa;
- documentacao operacional.

## Fase 4 - Embed frontend/widget externo

Objetivo:

Criar base de widget/SDK/iframe para sistemas terceiros.

Possiveis entregas:

- endpoint de embed token curto;
- widget React isolado;
- contrato de configuracao;
- validacao de origem;
- tema controlado;
- escopo de dados por token.

Criterios:

- nenhuma dependencia de Admin API;
- token expira;
- sem secrets no cliente;
- OpenAPI separado ou tags claras.

## Fase 5 - Multi-tenant enterprise hardening

Objetivo:

Preparar a plataforma para uso enterprise ampliado.

Possiveis entregas:

- isolamento por tenant/organizacao;
- politicas por tenant;
- auditoria tenant-aware;
- dashboards multi-tenant;
- quotas;
- governanca de dados;
- SSO/Entra ID maduro.

Criterios:

- autorizacao tenant-aware;
- dados isolados;
- observabilidade por tenant;
- runbooks e alertas.

## Regra de fase

Nao antecipar fase futura dentro da fase atual sem beneficio claro. Preparar extensibilidade e diferente de implementar escopo prematuro.
