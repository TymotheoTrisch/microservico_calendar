# Indice Da Documentacao

Esta documentacao descreve o microservico como uma plataforma empresarial generica de integracao de eventos, consumers, Microsoft Graph, administracao, auditoria, telemetria, filas e reconciliacao.

## Documentos Principais

| Documento | Publico | Conteudo |
| --- | --- | --- |
| [ARCHITECTURE.md](ARCHITECTURE.md) | Desenvolvedores e arquitetos | Componentes, camadas, modelo conceitual, jobs e estrutura de pastas. |
| [SECURITY.md](SECURITY.md) | Seguranca, auditores e operadores | Autenticacao, autorizacao, secrets, logs, rate limit e checklist seguro. |
| [INTEGRATION_GUIDE.md](INTEGRATION_GUIDE.md) | Integradores externos | Consumers, credenciais, grants, payloads, autenticacao e boas praticas. |
| [OPERATIONS.md](OPERATIONS.md) | Operacao e suporte | Rotina operacional, logs, workers, scheduler, backup, restore e smoke test. |
| [DEPLOYMENT.md](DEPLOYMENT.md) | DevOps | Preparacao do servidor, deploy, cache, validacao e rollback. |
| [ADMIN_PANEL.md](ADMIN_PANEL.md) | Administradores e suporte | Funcionalidades e seguranca do painel administrativo. |
| [TROUBLESHOOTING.md](TROUBLESHOOTING.md) | Desenvolvimento e suporte | Problemas comuns e acoes de diagnostico. |
| [api/openapi.yaml](api/openapi.yaml) | Integradores | Contrato HTTP canonico da API. |

## Responsabilidades

- Desenvolvedor: arquitetura, testes, OpenAPI, integracao local e troubleshooting.
- Operador/DevOps: deploy, `.env`, banco, Redis, workers, scheduler, backup e restore.
- Integrador externo: consumers, credenciais, token operacional, payloads e tratamento de erros.
- Administrador: painel, grants, scopes, operations, contas, jobs, auditoria e reconciliacao.
- Auditor/seguranca: trilhas de auditoria, sanitizacao, rate limit, secrets e checklist seguro.

## Status

A documentacao vigente descreve o modelo atual do microservico generico. Documentos antigos especificos de produto foram consolidados aqui para evitar instrucoes divergentes.
