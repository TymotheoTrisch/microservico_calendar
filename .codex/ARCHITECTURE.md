# Architecture

Este arquivo resume a arquitetura. A especificacao completa esta em `system-architecture.md`, `backend-admin-architecture.md`, `frontend-admin-architecture.md`, `backend-folder-organization.md` e `frontend-folder-organization.md`.

## Modelo macro

Calendar Platform Enterprise e organizada em cinco camadas:

1. Public Integration API.
2. Admin Internal API.
3. Frontend Admin Panel.
4. Future Embed Frontend Base.
5. Observability, Audit, Jobs and Governance.

## Backend existente

O backend atual e Laravel/PHP e concentra:

- rotas em `routes/api.php`;
- controllers em `app/Http`;
- application services em `app/Application`;
- dominio em `app/Domain`;
- integracao Microsoft Graph em `app/Integrations/MicrosoftGraph`;
- persistencia e suporte infra em `app/Infrastructure`;
- migrations em `database/migrations`.

## Separacao publica/admin

A API publica e integravel por consumidores externos/internos e nao deve receber responsabilidades administrativas.

A API administrativa deve viver em `/api/admin/*`, com namespaces dedicados:

- `app/Http/Controllers/Admin/`
- `app/Application/Admin/`
- `app/Domain/Admin/`
- `app/Infrastructure/Admin/`

Essa separacao tambem deve existir em permissao, auditoria, contratos OpenAPI e frontend.

## Estado operacional

Operacoes Graph devem ser tratadas como workflow operacional:

- requisicao API valida contrato e cria intencao/job;
- `sync_jobs` guarda estado rastreavel;
- worker executa Graph;
- sucesso/falha atualiza diagnostico local;
- Admin API e painel exibem estado sem esconder divergencias.

## Regra de evolucao

Nao introduzir atalho que confunda:

- evento local com evento Graph;
- forward com adicionar participante;
- cancel/delete local com confirmacao Graph;
- API publica com API administrativa.
