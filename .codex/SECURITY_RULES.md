# Security Rules

Este arquivo resume as regras de seguranca. A fonte completa esta em `security-governance.md` e `permissions-matrix.md`.

## Regras obrigatorias

1. Admin API nunca reutiliza permissoes da API publica.
2. Toda rota admin exige autenticacao.
3. Toda rota admin exige permissao explicita.
4. Toda acao sensivel gera auditoria.
5. Toda operacao critica deve preservar `request_id`.
6. Jobs disparados por acoes admin devem carregar `correlation_id` quando aplicavel.
7. Dados sensiveis devem ser mascarados no frontend.
8. Tokens, secrets e credenciais nunca podem ser expostos em payload bruto.
9. A arquitetura deve preparar autenticacao SSO/Entra ID.

## Separacao de confianca

- Public Integration API confia em credenciais de consumidor/integracao.
- Admin Internal API confia em identidade administrativa autenticada.
- Frontend Admin Panel nunca recebe credenciais Graph ou tokens internos.
- Future Embed deve usar token curto, escopo minimo e origem controlada.

## Auditoria

Toda acao operacional sensivel deve registrar:

- actor;
- action;
- entity;
- result;
- before/after quando aplicavel;
- ip;
- user_agent;
- permission_used;
- request_id;
- correlation_id quando houver job.

## Principio

Se uma acao pode alterar estado operacional, reprocessar job, expor diagnostico sensivel ou afetar Graph, ela precisa de permissao e auditoria.
