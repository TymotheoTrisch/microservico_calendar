# Prompt Template

Use este modelo para tarefas futuras.

```text
Obrigatorio antes de responder:
1. Leia .codex/README.md.
2. Leia os documentos .codex lowercase relevantes para a tarefa.
3. Leia o codigo real envolvido.
4. Nao presuma comportamento: valide no codigo.

Foco:
[Public Integration API | Admin Internal API | Frontend Admin Panel | Future Embed | Observability/Audit/Jobs]

Objetivo:
[resultado esperado]

Regras:
- preservar separacao publica/admin;
- manter seguranca e auditoria;
- atualizar OpenAPI quando contrato mudar;
- nao chamar Graph real em testes;
- preservar fluxos fora do escopo;
- documentar validacoes executadas.

Entrega:
- arquivos alterados;
- comportamento final;
- contratos afetados;
- testes/validacoes;
- riscos remanescentes.
```
