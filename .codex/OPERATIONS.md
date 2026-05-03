# Operations

Este arquivo resume operacao. A especificacao completa esta em `observability-audit.md`, `backend-admin-architecture.md` e `admin-phase-1-modules.md`.

## Papel operacional da plataforma

O painel administrativo interno deve ser um centro de suporte e diagnostico de producao. Ele deve permitir entender:

- saude da aplicacao;
- contas Graph conectadas;
- jobs pendentes, concluidos e falhos;
- divergencias locais/Graph;
- diagnosticos de publicacao;
- historico de auditoria;
- acoes de retry/reprocessamento.

## Jobs

`sync_jobs` devem ser tratados como unidade operacional rastreavel:

- cada job precisa de tipo, status, payload e erro diagnosticavel;
- jobs criados por acoes admin devem ser correlacionados com a acao e o actor;
- falhas nao devem esconder o evento local de diagnostico;
- retries devem ser explicitos e auditados.

## Logs

Logs estruturados devem incluir:

- `request_id`;
- `correlation_id` quando houver job;
- `actor_id` quando houver usuario admin;
- `action`;
- `entity_type`;
- `entity_id`;
- `result`;
- erro normalizado.

## Diagnosticos

`publication_diagnostics` deve ser tratado como superficie funcional para suporte e painel admin. Estados como pending, failed e completed precisam ser legiveis e acionaveis.

## Regras de suporte

- Nao depender de chamada Graph em tempo real para listar dashboards.
- Preferir estado persistido e diagnosticavel.
- Expor erro claro sem revelar secrets.
- Toda acao operacional critica deve ter trilha de auditoria.
