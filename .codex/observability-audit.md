# Observability and Audit

## Objetivo

Tornar a plataforma diagnosticavel em producao, com rastreabilidade de requests, jobs, operacoes Graph e acoes administrativas.

## Request ID

Toda request deve ter `request_id`.

Uso:

- logs;
- responses;
- erros;
- audit logs;
- suporte;
- correlacao com jobs quando aplicavel.

## Correlation ID

Quando uma request cria job, o job deve carregar `correlation_id` ou referencia equivalente ao `request_id` original.

Uso:

- ligar acao admin ao job;
- ligar job ao erro Graph;
- reconstruir linha do tempo operacional.

## Logs estruturados

Campos recomendados:

- timestamp;
- level;
- message;
- request_id;
- correlation_id;
- actor_id;
- source_system;
- action;
- entity_type;
- entity_id;
- job_id;
- job_type;
- result;
- error_code;
- provider;
- provider_event_id quando permitido.

Nao logar secrets.

## Admin audit logs

Audit log e trilha de decisao e responsabilidade, nao apenas log tecnico.

Campos minimos:

- actor;
- action;
- entity;
- result;
- before;
- after;
- ip;
- user_agent;
- permission_used;
- request_id;
- correlation_id;
- created_at.

## Resultados

Use resultados normalizados:

- `success`;
- `failed`;
- `denied`;
- `validation_failed`;
- `queued`;
- `skipped`.

## Diagnostics

`publication_diagnostics` deve expor estado operacional de eventos:

- operacao pendente;
- operacao falha;
- ultima operacao concluida;
- job relacionado;
- erro normalizado;
- acao recomendada quando possivel.

## Jobs

Cada job deve ser rastreavel por:

- tipo;
- status;
- payload seguro;
- tentativa;
- erro;
- timestamps;
- relacao com evento/conta;
- request/correlation id.

## Painel administrativo como centro de suporte

O Frontend Admin Panel deve permitir responder rapidamente:

- o evento existe localmente?
- existe link Graph ativo?
- qual foi a ultima operacao?
- ha job pendente ou falho?
- qual request criou a operacao?
- quem disparou a acao?
- qual permissao foi usada?
- qual erro pode ser entregue ao suporte sem vazar segredo?

## Metricas iniciais

- jobs por status;
- jobs por tipo;
- tempo medio em fila;
- falhas Graph por categoria;
- contas com sync falho;
- eventos com diagnostics failed/pending;
- volume de acoes admin.
