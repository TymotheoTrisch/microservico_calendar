# Codex Execution Rules

## Regra principal

Toda execucao automatizada deve tratar o projeto como Calendar Platform Enterprise.

## Leitura obrigatoria

Antes de implementar:

1. `.codex/README.md`
2. Documento de arquitetura relevante.
3. Documento de seguranca relevante.
4. Documento de contrato relevante.
5. Codigo real envolvido.
6. OpenAPI quando contrato estiver envolvido.

## Validacao no codigo

Nao presumir comportamento. Validar em:

- `routes/api.php`;
- controllers;
- services;
- domain policies;
- repositories;
- migrations;
- testes existentes;
- OpenAPI/documentacao.

## Escopo

Classificar a tarefa antes de editar:

- Public Integration API;
- Admin Internal API;
- Frontend Admin Panel;
- Future Embed;
- Observability/Audit/Jobs;
- Documentation only.

## Regras de arquitetura

- Separar API publica e Admin API.
- Nao reutilizar permissao publica em admin.
- Nao reintroduzir `calendar_global_event`.
- Preservar `source_system=calendar_global`.
- Preservar Home Office, Blackout e Holiday fora do escopo.
- Manter `event_links` como verdade de vinculo Graph.
- Manter jobs diagnosticaveis.

## Regras de frontend

- Usar React, TypeScript, Vite, TanStack Query, Zod, React Router, Tailwind CSS, shadcn/ui e Recharts.
- Usar tipos de OpenAPI.
- Organizar por folders oficiais.
- Mascarar dados sensiveis.
- Nao criar landing page quando o pedido for painel/app.

## Regras de seguranca

- Toda rota admin autenticada.
- Toda rota admin autorizada por permissao.
- Toda acao sensivel auditada.
- Secrets nunca expostos.
- `request_id` preservado.

## Entrega esperada

Resposta final deve listar:

- arquivos alterados;
- comportamento/contrato alterado;
- validacoes executadas;
- riscos remanescentes;
- o que nao foi alterado.
