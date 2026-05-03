# Task Workflow

## Antes de executar

1. Ler `.codex/README.md`.
2. Ler os documentos lowercase relevantes.
3. Validar comportamento no codigo real.
4. Identificar qual superficie sera alterada: Public API, Admin API, Frontend Admin, Future Embed ou governanca operacional.

## Durante a execucao

- Manter escopo estrito.
- Nao alterar contratos sem OpenAPI.
- Nao criar permissao implicita.
- Nao remover contexto util sem migrar.
- Nao chamar Graph real em testes.
- Atualizar documentacao quando a semantica mudar.

## Para backend

- Separar controller, application service, domain policy e infrastructure.
- Usar namespaces admin para rotas admin.
- Garantir auditabilidade em acoes sensiveis.
- Preservar `request_id`.

## Para frontend admin

- Usar tipos derivados de OpenAPI.
- Organizar por features.
- Usar TanStack Query para dados remotos.
- Mascarar dados sensiveis.
- Nao acoplar telas diretamente.

## Ao finalizar

Relatar:

- arquivos alterados;
- comportamento novo;
- contratos afetados;
- testes/validacoes;
- riscos remanescentes.
