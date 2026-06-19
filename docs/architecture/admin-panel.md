# Arquitetura e Diagnostico do Painel Administrativo

## Objetivo

Este documento registra o estado atual do painel administrativo, os riscos
tecnicos identificados e a arquitetura alvo para sua evolucao. O painel deve
continuar separado da autenticacao operacional usada por Home Office e Calendar
Global.

## Estado atual

O painel e uma SPA React em `frontend/admin`, servida separadamente da Admin API
Laravel em `/api/admin/*`.

- O frontend possui 24 arquivos de pagina e 20 rotas protegidas.
- O backend possui 51 rotas administrativas: 3 publicas de autenticacao, 48
  protegidas por sessao e 45 protegidas tambem por permissao.
- As respostas consumidas pelo frontend sao validadas com Zod.
- O backend aplica autorizacao definitiva por `admin.auth` e
  `admin.permission`.
- Tokens administrativos sao opacos; o banco persiste somente o hash.
- Payloads operacionais exibidos pelo painel passam por sanitizacao no backend.

## Validacao executada

Validacoes automatizadas executadas em 6 de junho de 2026:

- `62` testes administrativos passaram, com `347` assertions.
- Lint do frontend concluiu sem erros e com 3 warnings.
- Build de producao concluiu, gerando um bundle JavaScript unico de
  `679.59 kB` (`185.90 kB` gzip).
- As rotas publicas de health responderam `200`.
- Rotas administrativas protegidas responderam `401` sem token.
- Nao existem testes automatizados de frontend, componentes, navegacao ou
  responsividade.

A inspecao visual autenticada de todas as telas deve ser repetida em navegador
desktop e mobile. Nesta validacao, a ferramenta de navegador autenticado nao
estava disponivel; portanto, a analise visual foi baseada na estrutura React,
classes responsivas, componentes compartilhados e build.

O servidor Vite local estava ouvindo na porta `5173`, mas retornou resposta
vazia no smoke HTTP. Isso impede afirmar que as rotas frontend estavam
funcionando em runtime nesta rodada.

### Cobertura de rotas

As chamadas usadas pelo frontend possuem rotas correspondentes no backend. Os
testes atuais cobrem autenticacao, permissao, eventos, jobs, contas, sync,
reconciliacao, auditoria, organizacao, Entra e seguranca.

Rotas sem happy path direto comprovado nos testes atuais:

- `GET /api/admin/consumers`;
- `GET /api/admin/security/users/{id}`;
- `GET /api/admin/security/roles/{id}`;
- `GET /api/admin/reconciliation/findings/{id}`.

Os endpoints de detalhe de usuario e role tambem nao sao usados pelo frontend.
O cliente possui metodo para atualizar permissoes de role, mas a tela atual e
somente leitura.

### Validacao por tela

| Tela | Situacao atual | Principal risco ou proxima validacao |
| --- | --- | --- |
| Login e troca de senha | Fluxos backend cobertos; layout compacto | Validar visualmente erros longos, redirect Entra e mobile |
| Dashboard | Contrato e permissao cobertos | Medir queries e tempo com massa real |
| Health | Contrato coberto; nao chama Graph live | Confirmar se o indicador de fila representa saude real |
| Eventos | Listagem e filtros cobertos | Eliminar consultas adicionais por evento |
| Detalhe de evento | Detalhe, telemetry e acoes cobertos | Pagina grande; validar payloads longos e mobile |
| Sync status | Endpoint coberto | Herda custo elevado da listagem de contas |
| Contas Outlook | Leitura, perfis e acoes cobertos | Maior risco de N+1/O(n x m), modal alto e pagina de 471 linhas |
| Jobs | Listagem, detalhe e reprocessamento cobertos | Validar payloads extensos e volume alto |
| Reconciliacao | Resumo, alertas e acoes cobertos | Eliminar ultimo job consultado por finding |
| Detalhe de reconciliacao | Rota usada pelo frontend | Adicionar happy path direto para o endpoint de detalhe |
| Erros de integracao | Contrato e sanitizacao cobertos | Validar busca e payloads grandes em producao |
| Auditoria | Contrato e sanitizacao cobertos | Planejar retencao e indices para crescimento |
| Consumers | Rota e tela existem | Adicionar teste direto; tela continua read-only |
| Organizacao | Happy path coberto | Evitar carregar ate 1000 contas em memoria |
| Configuracao Entra | Happy path sanitizado coberto | Manter somente leitura e sem secrets |
| Usuarios | CRUD, status e senha cobertos | Endpoint de detalhe sem uso/teste direto |
| Roles | Lista e update backend cobertos | Tela nao permite editar; login pode sobrescrever permissoes |
| Sessoes | Lista, refresh e revogacao cobertos | Reduzir escrita de `last_seen_at` |
| Inspecao de token | Tokens opacos e JWT cobertos sem exposicao | Manter ferramenta restrita e auditada |
| Teste de token operacional | Fluxo implementado e nao persiste secret | Requer smoke humano Entra em ambiente real |

## Diagnostico por risco

### Risco critico: permissoes de roles podem ser sobrescritas

`AdminAuthTokenService::issueSession()` executa `syncDefaultRoles()` ao emitir
ou renovar uma sessao. Esse metodo remove e recria as permissoes das roles
padrao.

Ao mesmo tempo, a Admin API permite alterar permissoes de roles. Assim, uma
alteracao feita pela API pode ser revertida silenciosamente no proximo login ou
refresh.

Direcao:

- executar sincronizacao de catalogo somente em migration, deploy ou comando
  administrativo explicito;
- definir se roles padrao sao imutaveis ou customizaveis;
- adicionar teste que altera uma role, emite nova sessao e confirma a politica
  escolhida.

### Risco alto: consultas N+1 e crescimento nao linear

As listagens administrativas executam consultas adicionais para cada item:

- contas: governance, checkpoint e ultimo job por conta;
- eventos: link, jobs e ultimo erro por evento;
- reconciliacao: ultimo job por finding.

`accountGovernance()` ainda carrega todas as contas habilitadas para cada conta
listada, criando comportamento proximo de O(n x m). Com dados reais, as telas
de contas, eventos, sync status e reconciliacao tendem a degradar rapidamente.

Direcao:

- criar read models ou queries agregadas especificas para cada tela;
- carregar relacionamentos e ultimos registros em lote;
- separar resumo de governance da listagem e carregar detalhe sob demanda;
- adicionar limites de query e testes de desempenho com massa representativa.

### Risco alto: endpoints de autenticacao admin sem rate limit HTTP

`/api/admin/auth/login`, `/api/admin/auth/entra-login` e
`/api/admin/auth/refresh` nao usam middleware de rate limit. O login local
possui lockout por usuario conhecido, mas isso nao protege integralmente o
endpoint, o bootstrap, o login Entra ou o refresh contra abuso distribuido.

Direcao:

- aplicar rate limit separado para login, Entra e refresh;
- usar chave composta por IP, identidade normalizada e tipo de fluxo;
- auditar bloqueios sem registrar tokens ou senhas.

### Risco alto: sessao no localStorage sem defesa CSP documentada

O token opaco administrativo completo e persistido em `localStorage`. Essa
escolha simplifica a SPA, mas aumenta o impacto de qualquer XSS. Nao foi
encontrada uma Content Security Policy versionada no repositorio.

Direcao:

- preferir cookie `HttpOnly`, `Secure` e `SameSite` para a sessao do painel;
- se a migracao nao for imediata, aplicar CSP restritiva, revisar dependencias
  e reduzir o TTL do token persistido;
- manter token Entra, secrets e payloads sensiveis fora de storage e logs.

### Risco medio: navegacao nao respeita permissoes do usuario

O menu renderiza todos os modulos para todos os usuarios autenticados. O
backend bloqueia corretamente acessos sem permissao, mas o usuario recebe telas
com erro `403`, chamadas desnecessarias e uma navegacao que nao representa seu
papel.

Direcao:

- associar cada rota e item de menu a uma permissao;
- ocultar modulos inacessiveis e desabilitar apenas acoes contextuais;
- manter a validacao definitiva no backend.

### Risco medio: bundle inicial unico e grande

Todas as paginas sao importadas diretamente em `AdminRoutes.tsx`. O build gera
um unico bundle JavaScript de `679.59 kB`.

Direcao:

- usar `React.lazy` por modulo;
- separar MSAL, schemas e ferramentas de diagnostico em chunks;
- definir budget de bundle no CI.

### Risco medio: escrita de sessao em toda request

`actorFromToken()` atualiza `admin_sessions.last_seen_at` em toda request
autenticada. Em uso intenso, leituras do painel geram escrita constante no
banco e aumentam contencao e volume de WAL.

Direcao:

- atualizar `last_seen_at` somente apos uma janela minima;
- considerar cache ou atualizacao assincrona;
- medir antes e depois com concorrencia representativa.

### Risco medio: refresh pode deixar estado React desatualizado

O interceptor Axios renova a sessao e atualiza `localStorage`, mas nao atualiza
o estado mantido por `AuthProvider`. Ate o proximo refresh controlado pelo
provider ou reload, expiracao, usuario e permissoes podem ficar divergentes.

Direcao:

- centralizar renovacao em um unico session manager;
- publicar mudancas de sessao para o provider;
- testar concorrencia de requests `401`, rotacao de token e mudanca de
  permissao.

### Risco medio: ausencia de testes frontend e regressao visual

Nao existem testes de componentes, rotas, estados de erro, permissoes ou
responsividade. Os testes de backend garantem contratos e autorizacao, mas nao
detectam menu quebrado, modal fora da viewport ou texto longo sobreposto.

Direcao:

- adicionar testes unitarios para auth, permissoes, schemas e formatadores;
- adicionar testes de integracao para paginas criticas;
- adicionar smoke E2E desktop/mobile para login, dashboard, eventos, contas,
  jobs, reconciliacao e seguranca.

### Risco baixo: ergonomia e organizacao visual

- O menu mobile contem muitos itens em uma faixa horizontal rolavel.
- Modais de contas nao possuem limite de altura e scroll interno explicito.
- Email no header nao possui truncamento para valores longos.
- `CalendarAccountsPage`, `EventDetailsPage` e `ReconciliationPage` concentram
  muitas responsabilidades.
- A tela de roles e somente leitura, apesar de existir endpoint cliente para
  atualizar permissoes.

Direcao:

- adotar drawer/menu agrupado no mobile;
- padronizar modal responsivo e tratamento de texto longo;
- dividir paginas grandes por feature e operacao;
- alinhar funcionalidades visiveis com os endpoints realmente suportados.

## Arquitetura alvo

### Frontend

- `routes`: declaracao lazy e metadados de permissao por rota.
- `features`: modulos isolados de dashboard, eventos, contas, jobs,
  reconciliacao e seguranca.
- `api`: cliente gerado ou validado a partir do OpenAPI, com schemas Zod nas
  fronteiras.
- `auth`: session manager unico, preferencialmente baseado em cookie HttpOnly.
- `shared`: tabelas, modais, filtros, estados e layout responsivos testados.

### Backend

- autenticacao admin com rate limit, rotacao atomica e auditoria sanitizada;
- sincronizacao de roles fora do caminho de login;
- queries/read models projetados por tela, sem consultas por item;
- endpoints de detalhe para dados caros que nao pertencem a listagens;
- metricas de latencia, quantidade de queries, erros e bloqueios de auth.

### Qualidade

- contratos e permissoes testados no backend;
- componentes e auth testados no frontend;
- smoke E2E em desktop e mobile;
- budgets de bundle, latencia e quantidade maxima de queries no CI.

## Ordem de execucao

### Fase 1: corrigir seguranca e consistencia

1. Remover `syncDefaultRoles()` do caminho de emissao e refresh de sessao.
2. Definir politica de mutabilidade das roles padrao e cobrir com testes.
3. Aplicar rate limit aos endpoints de autenticacao admin.
4. Centralizar o refresh da sessao e eliminar divergencia entre React e
   storage.

### Fase 2: estabilizar desempenho

1. Medir queries e latencia com massa de contas, eventos e findings.
2. Eliminar N+1 de contas, eventos e reconciliacao.
3. Reduzir escritas de `last_seen_at`.
4. Adicionar budgets de desempenho.

### Fase 3: melhorar experiencia e estrutura frontend

1. Tornar menu e rotas conscientes de permissao.
2. Implementar lazy loading e budget de bundle.
3. Padronizar modais, textos longos e navegacao mobile.
4. Dividir paginas grandes em features testaveis.

### Fase 4: criar cobertura de interface

1. Adicionar testes unitarios e de integracao frontend.
2. Adicionar smoke E2E desktop/mobile com usuarios de perfis diferentes.
3. Executar auditoria visual autenticada antes de cada release relevante.
