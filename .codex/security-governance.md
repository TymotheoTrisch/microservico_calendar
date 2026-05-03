# Security Governance

## Objetivo

Definir a base de seguranca para Admin API, Frontend Admin Panel, Public Integration API e Future Embed.

## Separacao de superficies

### Public Integration API

Usada por sistemas consumidores. Autenticacao e autorizacao seguem contratos de integracao existentes.

### Admin Internal API

Usada por usuarios administrativos internos. Deve ter autenticacao propria e permissao explicita.

### Frontend Admin Panel

Cliente interno da Admin API. Nao e fonte de verdade de seguranca.

### Future Embed

Futuro cliente externo com token curto e escopo limitado.

## Regras obrigatorias para Admin API

1. Nunca reutilizar permissoes da API publica.
2. Toda rota exige autenticacao.
3. Toda rota exige permissao explicita.
4. Toda acao sensivel gera auditoria.
5. Toda operacao critica preserva `request_id`.
6. Toda operacao que cria job deve preservar `correlation_id`.
7. Tokens e credenciais nunca sao expostos em payload bruto.
8. Dados sensiveis sao mascarados quando exibidos no frontend.
9. Preparar autenticacao SSO/Entra ID.

## Autenticacao admin

Fase 1 pode usar mecanismo interno inicial, mas a arquitetura deve permitir:

- SSO/Entra ID;
- mapeamento de usuario para permissoes;
- revogacao;
- auditoria de login/logout;
- sessao segura.

## Autorizacao

Permissoes devem ser granulares. Roles podem ser presets, mas a decisao deve ser baseada em permissao.

Exemplos:

- `admin.dashboard.read`
- `admin.events.read`
- `admin.jobs.retry`
- `admin.audit.read`

Ver `permissions-matrix.md`.

## Dados sensiveis

Nunca retornar bruto:

- access token;
- refresh token;
- client secret;
- assinatura interna;
- headers completos de autenticacao;
- payload Graph contendo segredo.

Mascarar:

- emails quando perfil nao tiver permissao integral;
- IDs externos quando desnecessarios;
- mensagens de erro de provedor que contenham dados internos.

## Auditoria obrigatoria

Acoes sensiveis:

- retry de job;
- reprocessamento;
- sync manual;
- alteracao futura de consumer/token;
- alteracao futura de permissao;
- operacao que impacta Graph.

Campos minimos:

- actor;
- action;
- entity_type;
- entity_id;
- result;
- before;
- after;
- ip;
- user_agent;
- permission_used;
- request_id;
- correlation_id.

## Frontend

O frontend deve:

- esconder acoes sem permissao;
- tratar `403` de forma clara;
- exibir `request_id` em erros;
- nao salvar secrets em localStorage;
- nao logar payload sensivel no console.

## Future Embed

O embed deve usar:

- token curto;
- escopo por recurso;
- origem permitida;
- expiracao;
- revogacao;
- nenhum acesso administrativo.
