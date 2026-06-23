# Painel Administrativo

## Objetivo

O painel admin oferece uma interface operacional para suporte, seguranca e administracao da plataforma sem depender de consultas manuais ao banco ou ao Microsoft Graph.

## Funcionalidades

- Dashboard operacional.
- Consumers, credenciais, grants, scopes e operations.
- Contas de calendario e perfis de acesso.
- Eventos, detalhe de evento e calendar view.
- Sync status.
- Jobs e reprocessamento.
- Audit logs.
- Integration errors.
- Reconciliation e alertas.
- Security roles e sessoes administrativas.
- Teste administrativo de token operacional para suporte controlado.

## Seguranca No Painel

- Admin API usa sessao administrativa opaca.
- Cada rota exige permissao explicita.
- O teste de token operacional deve estar bloqueado em producao.
- O frontend nao deve armazenar secrets.
- `sessionStorage` pode guardar apenas caminho pos-login.
- Erros de API devem exibir `request_id` quando disponivel para suporte.

## Fluxos Operacionais

### Consumers

Use para cadastrar sistemas externos, origem, credenciais e permissoes. Desativar um consumer bloqueia emissao e uso de sessoes operacionais.

### Eventos

Use para suporte de listagem, detalhe, diagnostico de publicacao, telemetry e reprocessamento relacionado ao evento.

### Jobs

Use para acompanhar estados pendente, processando, concluido, falho e reprocessavel. Jobs Graph usam nomes `graph_event_*`.

### Reconciliation

Use para encontrar divergencias locais entre evento, link de provider, jobs e checkpoints. Acoes automaticas so devem rodar quando marcadas como seguras.

## Troubleshooting Rapido

- Erro de contrato da API: conferir schema Zod, resposta da Admin API e `request_id`.
- Sem permissao: revisar role administrativa.
- Falha de credencial: criar nova credencial e guardar o secret uma unica vez.
- Job falho: abrir detalhe, verificar erro sanitizado e reprocessar se permitido.
- Falha Graph: revisar credentials, permissoes Microsoft Graph, tenant e rate limit.
