# Documentacao

Esta pasta contem apenas documentacao atual de arquitetura, operacao e integracao.
Planos concluídos, checklists de implementacao e auditorias historicas foram removidos.
Regras para agentes e contribuidores ficam em [`AGENTS.md`](../AGENTS.md).

## Comece aqui

- [Visao geral](architecture/overview.md)
- [Arquitetura do sistema](architecture/system.md)
- [Arquitetura e diagnostico do painel administrativo](architecture/admin-panel.md)
- [Desenvolvimento local](guides/local-development.md)
- [Guia da API](guides/api.md)
- [API externa de integracao de calendario](integrations/external-api.md)
- [OpenAPI](api/openapi.yaml)
- [Backlog resumido](BACKLOG.md)

## Estrutura

### `architecture/`

Decisoes estruturais atuais, limites de responsabilidade, modelo de dominio e
organizacao do codigo.

### `guides/`

Guias transversais de autenticacao, seguranca, sincronizacao, observabilidade,
reconciliacao e uso do painel administrativo.

### `integrations/`

Contratos e fluxos especificos para Home Office, Calendar Global, Microsoft
Graph e autenticacao operacional em nome de usuario.

### `operations/`

Runbooks de deploy e testes manuais que dependem de ambiente real.

### `api/`

Contrato OpenAPI canonico da aplicacao.

## Regra de manutencao

- Documente o estado atual, nao o historico de implementacao.
- Registre trabalho futuro somente em `BACKLOG.md`.
- Nao crie novos arquivos de plano ou checklist dentro do repositorio.
- Atualize o OpenAPI junto com alteracoes de contrato HTTP.
