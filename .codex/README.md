# Calendar Platform Enterprise - Codex Governance

Esta pasta e a central de contexto tecnico para execucoes automatizadas no projeto **Calendar Platform Enterprise**.

O sistema nao deve mais ser interpretado apenas como um microservico backend de integracao Microsoft Graph/Calendar. A direcao oficial e uma plataforma corporativa composta por:

1. Public Integration API.
2. Admin Internal API.
3. Frontend Admin Panel.
4. Future Embed Frontend Base.
5. Camada de observabilidade, auditoria, jobs e governanca operacional.

## Leitura obrigatoria para novas execucoes

Antes de alterar codigo, leia estes documentos:

1. `product-vision.md`
2. `system-architecture.md`
3. `codex-execution-rules.md`
4. `api-contract-guidelines.md`
5. `security-governance.md`
6. `observability-audit.md`
7. `backend-folder-organization.md`
8. `backend-admin-architecture.md`
9. `frontend-folder-organization.md`
10. `frontend-admin-architecture.md`
11. `permissions-matrix.md`
12. `implementation-roadmap.md`
13. `admin-phase-1-modules.md`

Os arquivos historicos em caixa alta foram preservados como contexto complementar, mas os documentos acima sao a fonte principal de governanca daqui em diante.

## Principios de execucao

- Validar comportamento no codigo real antes de presumir.
- Manter separacao clara entre API publica e API administrativa.
- Nao reutilizar permissoes, autenticacao ou semantica operacional da API publica em rotas admin.
- Tratar `source_system=calendar_global` como identidade funcional do Calendar Global.
- Preservar `event_links` como vinculo operacional com Microsoft Graph.
- Manter observabilidade, auditoria e `request_id` como requisitos de produto, nao como detalhe tecnico.
- Atualizar OpenAPI e documentacao sempre que contratos mudarem.
- Nao criar atalhos temporarios sem plano de remocao.

## Superficies da plataforma

- **Public Integration API**: contratos integraveis para eventos, calendar view, acoes de calendario, sync e suporte futuro a embed token.
- **Admin Internal API**: rotas `/api/admin/*` para operacao, suporte, auditoria, saude, jobs, contas Graph e acoes controladas.
- **Frontend Admin Panel**: primeira fase frontend; painel interno corporativo para diagnostico e operacao.
- **Future Embed Frontend Base**: widget/SDK/iframe externo com token curto para sistemas terceiros.
- **Governanca operacional**: logs estruturados, audit logs, jobs rastreaveis, diagnosticos e politicas de seguranca.

## Regra de ouro

Toda implementacao futura deve responder claramente:

- qual superficie da plataforma esta sendo alterada;
- qual contrato e afetado;
- qual permissao e exigida;
- qual evento de auditoria e gerado;
- como o erro fica diagnosticavel;
- como o frontend consome o contrato tipado;
- como a mudanca e validada.
