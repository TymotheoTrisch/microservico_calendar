# Arquitetura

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
