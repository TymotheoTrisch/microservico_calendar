# Frontend Admin Structure

- `app`: providers globais e raiz da aplicacao.
- `routes`: declaracao de rotas e protecao por autenticacao.
- `layouts`: composicao visual das areas autenticada e publica.
- `pages`: telas roteaveis, mantendo a primeira fase simples.
- `features`: espaco reservado para modulos com hooks, componentes e regras locais.
- `shared`: componentes reutilizaveis, utilitarios e constantes.
- `api`: client HTTP tipado e funcoes de consumo da Admin API.
- `auth`: persistencia de sessao e helpers de permissao.
- `types` e `schemas`: contratos TypeScript e validacao Zod.
