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

O plano detalhado e a ordem de execucao oficial estao em
[`architecture/admin-panel.md`](architecture/admin-panel.md). Este backlog nao
substitui esse documento; ele lista apenas os proximos itens ainda abertos.

1. Finalizar Fase 2 do painel com medicao de latencia usando massa real de
   contas, eventos e findings.
2. Definir budget formal de tempo de resposta para rotas administrativas
   criticas.
3. Validar em homologacao/producao os atributos reais do cookie administrativo
   (`HttpOnly`, `Secure`, `SameSite`, path e dominio) atras do proxy HTTPS.
4. Continuar a divisao de paginas grandes do admin em features testaveis,
   priorizando detalhe de evento e reconciliacao.
5. Adicionar smoke E2E desktop/mobile autenticado e validacao visual.
