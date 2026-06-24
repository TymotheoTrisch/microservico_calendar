# Arquitetura e Diagnostico do Painel Administrativo

## Objetivo

Este documento registra o estado atual do painel administrativo, os riscos
tecnicos identificados e a arquitetura alvo para sua evolucao. O painel deve
continuar separado da autenticacao operacional usada por HR System e Calendar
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

Validacoes automatizadas executadas em 7 de junho de 2026 apos hardening:

- `84` testes direcionados do painel passaram, com `428` assertions.
- A suite completa Docker passou com `431` testes e `2612` assertions.
- Lint do frontend concluiu sem warnings.
- Build de producao concluiu com rotas lazy e chunks separados.
- Bundle JavaScript inicial caiu de `679.59 kB` para cerca de `320 kB`.
- Route list confirmou `51` rotas administrativas.
- `npm run test` do frontend passou com cobertura inicial de permissoes, menu
  administrativo e storage de sessao.
- `npm run build:ci` passou validando budget de bundle.
- A listagem admin de eventos passou a ter budget automatizado de queries para
  resultado paginado.
- A SPA admin passou a declarar Content Security Policy no `index.html`.

Validacoes automatizadas adicionais em 7 de junho de 2026 apos migracao de
sessao administrativa para cookie:

- `68` testes direcionados de Admin API passaram, com `389` assertions.
- `npm run test`, `npm run lint` e `npm run build` passaram no frontend.
- O login administrativo passou a ter teste cobrindo resposta sem `data.token`,
  cookie de sessao `HttpOnly` e autenticacao subsequente somente via cookie.
- O logout administrativo passou a limpar o cookie e revogar a sessao
  persistida.

A inspecao visual autenticada de todas as telas deve ser repetida em navegador
desktop e mobile. Nesta validacao, a ferramenta de navegador autenticado nao
estava disponivel; portanto, a analise visual foi baseada na estrutura React,
classes responsivas, componentes compartilhados e build.

O projeto ainda nao possui Playwright ou runner E2E instalado no
`frontend/admin`; por isso, smoke visual autenticado permanece como validacao
manual/CI futura.

O servidor Vite local estava ouvindo na porta `5173`, mas retornou resposta
vazia no smoke HTTP. Isso impede afirmar que as rotas frontend estavam
funcionando em runtime nesta rodada.

### Cobertura de rotas

As chamadas usadas pelo frontend possuem rotas correspondentes no backend. Os
testes atuais cobrem autenticacao, permissao, eventos, jobs, contas, sync,
reconciliacao, auditoria, organizacao, Entra e seguranca.

Todas as rotas chamadas diretamente pelo frontend possuem rota backend
correspondente. Os endpoints de detalhe de usuario, role e finding de
reconciliacao passaram a ter happy path coberto na API, mesmo quando parte deles
nao e usada diretamente pela interface atual.

### Validacao por tela

| Tela | Situacao atual | Principal risco ou proxima validacao |
| --- | --- | --- |
| Login e troca de senha | Fluxos backend cobertos; layout compacto | Validar visualmente erros longos, redirect Entra e mobile |
| Dashboard | Contrato e permissao cobertos | Medir queries e tempo com massa real |
| Health | Contrato coberto; nao chama Graph live | Confirmar se o indicador de fila representa saude real |
| Eventos | Listagem, filtros e budget de queries cobertos | Medir latencia com massa real e revisar indices se necessario |
| Detalhe de evento | Detalhe, telemetry e acoes cobertos | Pagina grande; validar payloads longos e mobile |
| Sync status | Endpoint coberto | Herda custo elevado da listagem de contas |
| Contas Outlook | Leitura, perfis, acoes e modais responsivos cobertos por build | Validar visualmente com dados longos e massa real |
| Jobs | Listagem, detalhe e reprocessamento cobertos | Validar payloads extensos e volume alto |
| Reconciliacao | Resumo, alertas, acoes e listagem com latest job em lote cobertos | Validar tempo com volume alto de findings |
| Detalhe de reconciliacao | Happy path direto coberto e retorna latest job | Validar payload longo e mobile |
| Erros de integracao | Contrato e sanitizacao cobertos | Validar busca e payloads grandes em producao |
| Auditoria | Contrato e sanitizacao cobertos | Planejar retencao e indices para crescimento |
| Consumers | Rota, tela e teste direto existem | Tela continua read-only por decisao funcional atual |
| Organizacao | Happy path coberto | Evitar carregar ate 1000 contas em memoria |
| Configuracao Entra | Happy path sanitizado coberto | Manter somente leitura e sem secrets |
| Usuarios | CRUD, detalhe, status e senha cobertos | Validar visualmente formularios longos e estados de erro |
| Roles | Lista, detalhe e update backend cobertos; login nao sobrescreve permissoes | Tela ainda nao permite editar permissoes |
| Sessoes | Lista, refresh, revogacao e reducao de escrita cobertos | Medir concorrencia em ambiente com uso real |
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

Status em 7 de junho de 2026: corrigido. Login, refresh e listagem de roles nao
ressincronizam permissoes de forma destrutiva. O comando `admin:sync-roles`
continua sendo a acao explicita para restaurar o catalogo padrao.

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

Status em 7 de junho de 2026: parcialmente corrigido. A listagem de Contas
Outlook carrega ultimos jobs/checkpoints em lote e reutiliza contas operadoras
no calculo de governance. A reconciliacao carrega `latest_job` em lote para a
pagina atual, e o detalhe de finding tambem reaproveita a busca em lote para o
evento consultado. A listagem de eventos passou a paginar no banco antes de
mapear os eventos canonicos e aplica filtros de publication/operation por
subqueries SQL. Tambem ha budget automatizado de queries para a listagem
paginada. Ainda falta medir latencia com massa real e definir budget formal de
tempo de resposta.

### Risco alto: endpoints de autenticacao admin sem rate limit HTTP

`/api/admin/auth/login`, `/api/admin/auth/entra-login` e
`/api/admin/auth/refresh` nao usam middleware de rate limit. O login local
possui lockout por usuario conhecido, mas isso nao protege integralmente o
endpoint, o bootstrap, o login Entra ou o refresh contra abuso distribuido.

Direcao:

- aplicar rate limit separado para login, Entra e refresh;
- usar chave composta por IP, identidade normalizada e tipo de fluxo;
- auditar bloqueios sem registrar tokens ou senhas.

Status em 7 de junho de 2026: corrigido para login local, login Entra e refresh
administrativos, com headers `Retry-After` e auditoria sanitizada.

### Risco alto: sessao exposta ao JavaScript

O token opaco administrativo completo era persistido em `localStorage`. Essa
escolha simplificava a SPA, mas aumentava o impacto de qualquer XSS. A
arquitetura segura definida para producao e sessao por cookie `HttpOnly`.

Direcao:

- preferir cookie `HttpOnly`, `Secure` e `SameSite` para a sessao do painel;
- se a migracao nao for imediata, aplicar CSP restritiva, revisar dependencias
  e reduzir o TTL do token persistido;
- manter token Entra, secrets e payloads sensiveis fora de storage e logs.

Status em 7 de junho de 2026: corrigido para o fluxo principal. A Admin API
define cookie de sessao `HttpOnly`, `SameSite=Lax`, path `/api/admin` e
`Secure` por padrao em producao. Por padrao, `data.token` nao e retornado nas
respostas de login, refresh e login Entra (`ADMIN_EXPOSE_TOKEN_IN_RESPONSE=false`).
O frontend envia credenciais com `withCredentials`, aceita sessoes sem token no
JSON e usa o cookie para refresh/logout. A exposicao do token no corpo da
resposta fica como compatibilidade controlada para testes ou ferramentas
manuais, quando explicitamente habilitada. A Admin API tambem retorna
`no-store`, `X-Frame-Options`, `X-Content-Type-Options`,
`Content-Security-Policy`, `Referrer-Policy` e `Permissions-Policy`; o
`index.html` do frontend declara Content Security Policy restritiva. Ainda falta validar os atributos reais do cookie atras do
proxy HTTPS de homologacao/producao.

### Navegacao respeita permissoes do usuario

O menu renderiza somente modulos permitidos para a sessao autenticada e as rotas
do frontend tambem aplicam `ProtectedRoute` com permissao explicita. O backend
bloqueia acessos sem permissao mesmo quando a URL e chamada manualmente.

Direcao:

- associar cada rota e item de menu a uma permissao;
- ocultar modulos inacessiveis e desabilitar apenas acoes contextuais;
- manter a validacao definitiva no backend.

Status em 7 de junho de 2026: corrigido no frontend. Menu e rotas renderizadas
passaram a exigir permissao minima no cliente, mantendo o backend como barreira
definitiva.

### Risco medio: bundle inicial ainda grande

As paginas roteaveis usam `React.lazy`, mas o chunk principal ainda fica acima
do limite recomendado pelo Vite por concentrar providers, schemas, cliente HTTP
e dependencias compartilhadas.

Direcao:

- separar MSAL, schemas e ferramentas de diagnostico em chunks;
- definir budget de bundle no CI.

Status em 7 de junho de 2026: corrigido. Rotas foram convertidas para lazy
loading e o bundle inicial caiu para aproximadamente `320 kB` no build validado.
O projeto passou a ter verificacao de budget para o bundle inicial e chunk MSAL
em CI.

### Risco medio: escrita de sessao em toda request

`actorFromToken()` atualiza `admin_sessions.last_seen_at` em toda request
autenticada. Em uso intenso, leituras do painel geram escrita constante no
banco e aumentam contencao e volume de WAL.

Direcao:

- atualizar `last_seen_at` somente apos uma janela minima;
- considerar cache ou atualizacao assincrona;
- medir antes e depois com concorrencia representativa.

Status em 7 de junho de 2026: corrigido parcialmente. `last_seen_at` passou a
ser gravado somente fora da janela configuravel
`ADMIN_SESSION_LAST_SEEN_WRITE_INTERVAL_SECONDS`.

### Risco medio: refresh pode deixar estado React desatualizado

O interceptor Axios renova a sessao e atualiza o armazenamento local de estado
na SPA, mas nao deve depender de token exposto ao JavaScript. Ate a
centralizacao do session manager, expiracao, usuario e permissoes podiam ficar
divergentes.

Direcao:

- centralizar renovacao em um unico session manager;
- publicar mudancas de sessao para o provider;
- testar concorrencia de requests `401`, rotacao de token e mudanca de
  permissao.

Status em 7 de junho de 2026: corrigido. O storage administrativo emite evento
de mudanca de sessao, o `AuthProvider` reidrata o estado quando a sessao muda, e
o refresh passou a ser centralizado em `adminSessionManager`, compartilhado pelo
provider e pelo interceptor Axios. O frontend tambem possui teste automatizado
garantindo que refreshes concorrentes reutilizam a mesma promessa, inclusive em
sessao cookie-only sem token no JSON.

### Risco medio: ausencia de testes frontend e regressao visual

Nao existem testes de componentes, rotas, estados de erro, permissoes ou
responsividade. Os testes de backend garantem contratos e autorizacao, mas nao
detectam menu quebrado, modal fora da viewport ou texto longo sobreposto.

Direcao:

- adicionar testes unitarios para auth, permissoes, schemas e formatadores;
- adicionar testes de integracao para paginas criticas;
- adicionar smoke E2E desktop/mobile para login, dashboard, eventos, contas,
  jobs, reconciliacao e seguranca.

Status em 7 de junho de 2026: parcialmente corrigido. O frontend passou a ter
`npm run test` com cobertura inicial para permissoes, filtro de menu por perfil
e eventos de mudanca da sessao administrativa. Isso cobre parte de auth e
navegacao, mas ainda nao cobre componentes renderizados, paginas criticas,
smoke E2E autenticado nem regressao visual.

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

Status em 7 de junho de 2026: parcialmente corrigido. O menu mobile foi
substituido por drawer vertical com overlay, e os modais de Contas Outlook
passaram a ter altura maxima, scroll interno e fechamento consistente. Regras
puras de acesso/governance de `CalendarAccountsPage` foram extraidas para
`features/calendarAccounts/accountAccess.ts` e cobertas pelo runner leve do
frontend. Ainda faltam divisoes equivalentes para detalhe de evento e
reconciliacao.

## Arquitetura alvo

### Frontend

- `routes`: declaracao lazy e metadados de permissao por rota.
- `features`: modulos isolados de dashboard, eventos, contas, jobs,
  reconciliacao e seguranca.
- `api`: cliente gerado ou validado a partir do OpenAPI, com schemas Zod nas
  fronteiras.
- `auth`: session manager unico baseado em cookie HttpOnly por padrao.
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

Status: concluida para o escopo desta rodada.

1. Remover `syncDefaultRoles()` do caminho de emissao e refresh de sessao.
   Concluido.
2. Definir politica de mutabilidade das roles padrao e cobrir com testes.
   Concluido: roles padrao sao customizaveis no banco; `admin:sync-roles`
   continua sendo a acao explicita para restaurar catalogo padrao.
3. Aplicar rate limit aos endpoints de autenticacao admin. Concluido.
4. Centralizar o refresh da sessao e eliminar divergencia entre React e
   storage. Concluido: ha session manager unico, publicacao de mudancas para o
   provider e teste de concorrencia de refresh.

### proxima etapa: estabilizar desempenho

Status: parcialmente concluida.

1. Medir queries e latencia com massa de contas, eventos e findings.
   Parcialmente concluido por budgets automatizados de queries em rotas
   criticas; pendente com massa real de producao.
2. Eliminar N+1 de contas, eventos e reconciliacao. Concluido para os gargalos
   identificados nesta rodada: contas, reconciliacao e listagem paginada de
   eventos.
3. Reduzir escritas de `last_seen_at`. Concluido parcialmente com janela
   configuravel; falta medir concorrencia real.
4. Adicionar budgets de desempenho. Parcialmente concluido para quantidade de
   queries; pendente para latencia.

### Fase 3: melhorar experiencia e estrutura frontend

Status: parcialmente concluida.

1. Tornar menu e rotas conscientes de permissao. Concluido.
2. Implementar lazy loading e budget de bundle. Concluido.
3. Padronizar modais, textos longos e navegacao mobile. Parcialmente concluido:
   drawer mobile e modal compartilhado foram implementados; falta auditoria
   visual autenticada.
4. Dividir paginas grandes em features testaveis. Parcialmente concluido:
   regras de acesso/governance de `CalendarAccountsPage` foram extraidas e
   testadas; pendente para `EventDetailsPage` e `ReconciliationPage`.

### Fase 4: criar cobertura de interface

Status: iniciada, mas nao concluida.

1. Adicionar testes unitarios e de integracao frontend. Parcialmente feito para
   permissoes, menu e storage de sessao.
2. Adicionar smoke E2E desktop/mobile com usuarios de perfis diferentes.
   Pendente.
3. Executar auditoria visual autenticada antes de cada release relevante.
   Pendente.
