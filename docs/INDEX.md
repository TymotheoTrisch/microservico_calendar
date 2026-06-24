# Indice da documentacao

Esta documentacao descreve o microservico como uma plataforma empresarial
generica de integracao de eventos e calendario. O material esta dividido em
documentos executivos, guias detalhados e referencias de contrato para evitar
duplicacao sem perder o conteudo operacional necessario para desenvolvimento,
suporte, integracao externa e producao.

## Entrada rapida

| Documento | Publico | Conteudo |
| --- | --- | --- |
| [../README.md](../README.md) | Todos | Visao curta, capacidades, stack e comandos principais. |
| [ARCHITECTURE.md](ARCHITECTURE.md) | Arquitetos e desenvolvedores | Componentes, camadas, modelo conceitual, jobs e estrutura da aplicacao. |
| [SECURITY.md](SECURITY.md) | Seguranca, auditoria e operacao | Principios, autenticacao, autorizacao, rate limit, sanitizacao e checklist. |
| [INTEGRATION_GUIDE.md](INTEGRATION_GUIDE.md) | Integradores | Fluxo de integracao, consumers, credenciais, grants, payloads e boas praticas. |
| [OPERATIONS.md](OPERATIONS.md) | Operacao e suporte | Rotina de producao, workers, scheduler, logs, backup, restore e smoke test. |
| [DEPLOYMENT.md](DEPLOYMENT.md) | DevOps | Preparacao de servidor, build, migrations, cache, subida, validacao e rollback. |
| [ADMIN_PANEL.md](ADMIN_PANEL.md) | Administradores e suporte | Escopo do painel, telas, seguranca e diagnostico. |
| [TROUBLESHOOTING.md](TROUBLESHOOTING.md) | Desenvolvimento e suporte | Problemas comuns, causa provavel e acao recomendada. |
| [api/openapi.yaml](api/openapi.yaml) | Integradores e QA | Contrato HTTP canonico da API. |

## Referencias detalhadas

### Arquitetura

- [architecture/overview.md](architecture/overview.md): visao da plataforma e
  limites de responsabilidade.
- [architecture/system.md](architecture/system.md): componentes de backend,
  frontend, filas, banco, Redis, Graph e observabilidade.
- [architecture/domain-model.md](architecture/domain-model.md): modelo de dados
  e relacoes conceituais.
- [architecture/project-structure.md](architecture/project-structure.md):
  organizacao de pastas e responsabilidades.
- [architecture/admin-panel.md](architecture/admin-panel.md): arquitetura do
  painel administrativo e diagnostico.

### Guias de desenvolvimento e operacao funcional

- [guides/local-development.md](guides/local-development.md): ambiente local,
  Docker Compose, comandos e validacoes.
- [guides/api.md](guides/api.md): guia completo das rotas operacionais mais
  usadas, escopos e comportamento assincrono.
- [guides/authentication.md](guides/authentication.md): autenticacao
  operacional, admin, tokens opacos e grants.
- [guides/security.md](guides/security.md): hardening detalhado, RBAC,
  consumers, sessoes, auditoria e comandos.
- [guides/synchronization.md](guides/synchronization.md): full sync,
  incremental sync, range sync, checkpoints, jobs e scheduler.
- [guides/observability.md](guides/observability.md): health, telemetria,
  integration errors e diagnostico.
- [guides/publication-diagnostics.md](guides/publication-diagnostics.md):
  diagnostico de publicacao e vinculos com provider.
- [guides/reconciliation.md](guides/reconciliation.md): findings,
  reconciliacao, alertas e reparos seguros.
- [guides/admin-panel.md](guides/admin-panel.md): operacao detalhada do painel.
- [guides/best-practices.md](guides/best-practices.md): convencoes praticas de
  uso e manutencao.

### Integracoes

- [integrations/external-api.md](integrations/external-api.md): referencia
  extensa da API externa, incluindo rotas, payloads, autenticacao, erros,
  sincronizacao e reprocessamento.
- [integrations/user-token-flow.md](integrations/user-token-flow.md): fluxo
  `trusted_application_user` para aplicacoes confiaveis agindo em nome de
  usuario humano.
- [integrations/microsoft-graph-permissions.md](integrations/microsoft-graph-permissions.md):
  permissoes Microsoft Graph, endpoints e observacoes de configuracao.

## Leitura por perfil

- Desenvolvedor: `ARCHITECTURE.md`, `guides/api.md`,
  `guides/authentication.md`, `guides/synchronization.md` e
  `TROUBLESHOOTING.md`.
- Integrador externo: `INTEGRATION_GUIDE.md`,
  `integrations/external-api.md`, `integrations/user-token-flow.md` e
  `api/openapi.yaml`.
- Operacao/DevOps: `DEPLOYMENT.md`, `OPERATIONS.md`,
  `guides/local-development.md`, `guides/observability.md` e
  `guides/synchronization.md`.
- Administrador/suporte: `ADMIN_PANEL.md`, `guides/admin-panel.md`,
  `guides/publication-diagnostics.md` e `guides/reconciliation.md`.
- Auditor/seguranca: `SECURITY.md`, `guides/security.md`,
  `guides/authentication.md` e `integrations/microsoft-graph-permissions.md`.

## Regra de manutencao

- Documente o estado atual da aplicacao, nao a historia de refatoracoes.
- Preserve guias de referencia quando eles contiverem contratos, rotas,
  comandos ou diagnosticos uteis.
- Consolide duplicidade em documentos principais e deixe detalhes nos guias de
  referencia.
- Atualize `api/openapi.yaml` sempre que houver alteracao de contrato HTTP.
