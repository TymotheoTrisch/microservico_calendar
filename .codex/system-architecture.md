# System Architecture

## Arquitetura macro

Calendar Platform Enterprise e formada por cinco blocos:

```text
Consumers / Internal Systems
        |
        v
Public Integration API ---- Jobs / Graph Workers ---- Microsoft Graph
        |
        v
Local Calendar Data / Read Models / Event Links / Diagnostics
        ^
        |
Admin Internal API <---- Frontend Admin Panel
        |
        v
Audit Logs / Structured Logs / Operational Governance

Future Embed Widget -> Public/Embed Contracts -> Scoped short-lived tokens
```

## Public Integration API

API publica para consumidores integrados.

Ela deve:

- manter contratos existentes;
- validar regras de dominio;
- persistir intencoes operacionais;
- criar jobs quando operacoes externas forem assincronas;
- retornar erros padronizados;
- expor `publication_diagnostics` quando relevante.

Ela nao deve:

- carregar responsabilidades de suporte administrativo;
- expor dados internos de auditoria sem contrato especifico;
- depender de permissao admin.

## Admin Internal API

API interna em `/api/admin/*`.

Ela deve:

- exigir autenticacao admin;
- exigir permissao explicita por rota/acao;
- expor dados operacionais para suporte;
- permitir acoes sensiveis com auditoria;
- nunca retornar tokens ou secrets brutos;
- usar `meta.request_id` em responses.

## Frontend Admin Panel

Aplicacao React/TypeScript/Vite para uso corporativo interno.

Ela deve:

- consumir somente Admin API;
- usar tipos gerados de OpenAPI;
- exibir dados de operacao com densidade e clareza;
- mascarar dados sensiveis;
- aplicar RBAC no cliente apenas como UX, nunca como seguranca primaria;
- preservar rastreabilidade de acoes.

## Future Embed Frontend Base

Fase futura. Deve ser planejada sem contaminar o Admin Panel.

Principios:

- token curto;
- escopo minimo;
- origem controlada;
- contrato separado de Admin API;
- sem recursos de operacao interna.

## Dados e responsabilidades

### `calendar_events`

Evento local canonico.

### `calendar_event_read_models`

Projecao otimizada para consulta e listagens.

### `calendar_accounts`

Conta/mailbox dona da operacao de calendario.

### `event_links`

Vinculo local com provedor externo. Para Graph, contem `provider_event_id` e status operacional.

### `sync_jobs`

Unidade persistida de trabalho assincrono. Deve ser diagnosticavel e correlacionavel.

### Diagnostics

`publication_diagnostics` e superficie funcional para suporte. Deve refletir estados pending, failed e completed quando aplicavel.

## Fluxo de escrita com Graph

1. API valida contrato e regra local.
2. API persiste estado/intencao.
3. API cria `sync_job`.
4. Worker executa Graph.
5. Worker atualiza evento/link/read model/job.
6. Diagnostics e Admin API tornam resultado visivel.

## Fluxo de leitura

1. Public API consulta evento/read model conforme contrato publico.
2. Admin API consulta evento, link, jobs, diagnostics e auditoria conforme permissao.
3. Frontend Admin exibe estado operacional, nao apenas estado de calendario.

## Regra de nao divergencia invisivel

Qualquer fluxo que possa divergir entre local e Graph deve manter estado consultavel e diagnosticavel ate conclusao ou falha explicita.
