# Backlog resumido

Este documento registra apenas proximos passos ainda abertos. Detalhes de
implementacao ficam no Git, nos commits e nos pull requests.

## Validacoes de producao

- Executar smoke real de `trusted_application_user` com usuario Microsoft Entra.
- Validar integracao ponta a ponta com consumidores externos reais.
- Revisar variaveis de ambiente, secrets e permissoes Microsoft Graph antes de
  cada deploy.
- Testar backup e restore em banco temporario apos a primeira carga real.

## Melhorias operacionais

- Adicionar metricas e alertas para falhas de autenticacao, refresh e sync.
- Revisar particionamento, retencao e arquivamento para tabelas operacionais de
  alto crescimento.
- Definir budget formal de tempo de resposta para rotas administrativas
  criticas.
- Adicionar smoke E2E autenticado para fluxos principais do painel.

## Painel administrativo

- Medir latencia com massa real de contas, eventos, jobs e findings.
- Continuar a divisao de paginas grandes em features testaveis.
- Validar atributos reais de cookie administrativo atras do proxy HTTPS.
- Priorizar testes visuais para detalhe de evento, reconciliacao e jobs.
