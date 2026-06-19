# Backlog Resumido

Este documento registra somente os proximos passos relevantes. O historico
detalhado de implementacao permanece no Git e nos pull requests.

## Estado atual

- Microservico Laravel com modelo canonico local de calendarios e integracao
  assincrona com Microsoft Graph.
- Home Office e Calendar Global usam o mesmo contrato operacional e autorizacao
  baseada em perfis/grants.
- Rotas operacionais usam tokens opacos locais emitidos por `/api/auth/token`.
- `trusted_application_user` representa uma aplicacao confiavel agindo em nome
  de usuario Entra; `trusted_application` representa automacao tecnica.
- Refresh operacional e atomico, possui expiracao absoluta, revalida permissoes
  e revoga o token anterior.
- Painel administrativo separado da autenticacao operacional, com login local
  de emergencia e login Microsoft Entra.
- Read model, jobs, telemetry, reconciliacao e ferramentas administrativas
  estao disponiveis.

## Proximas validacoes

- Executar smoke real de `trusted_application_user` com usuario Entra.
- Validar integracao ponta a ponta com Home Office.
- Validar integracao ponta a ponta com Calendar Global.
- Revisar configuracoes e secrets dos ambientes de producao antes do deploy.

## Melhorias futuras

- Adicionar metricas e alertas para falhas de autenticacao e refresh.
- Revisar estrategia de particionamento/retencao para tabelas operacionais com
  crescimento elevado.
- Avaliar novos consumers somente por grants e perfis, sem regras baseadas em
  `source_system`.

## Painel administrativo

Prioridades detalhadas em
[`architecture/admin-panel.md`](architecture/admin-panel.md):

1. Remover sincronizacao de roles do caminho de login e refresh.
2. Aplicar rate limit nos endpoints de autenticacao administrativa.
3. Eliminar consultas N+1 nas telas de contas, eventos e reconciliacao.
4. Centralizar o refresh de sessao e reduzir a exposicao do token no browser.
5. Tornar menu e rotas conscientes de permissao.
6. Reduzir o bundle com carregamento sob demanda.
7. Adicionar testes frontend e smoke E2E desktop/mobile.
