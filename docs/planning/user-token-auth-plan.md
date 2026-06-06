# Planejamento: autenticacao por usuario para todas as rotas

> Status: substituido pelo plano atual em `docs/deploy/user-token-auth-plan.md`.
> Este arquivo foi mantido apenas como historico do rascunho anterior, que priorizava login humano. A decisao atual prioriza autenticacao local de integracao confiavel via `POST /api/auth/service-login`, especialmente para Home Office sem login individual dos funcionarios.
> Atualizacao de decisao: permissoes de lideres/operadores devem ser equivalentes em Home Office e Calendar Global. `source_system` e contexto/auditoria, nao fronteira de permissao.

## Objetivo

Substituir o uso obrigatorio de token M2M nas rotas operacionais por um modelo simples em que o Microsoft Entra ID confirma a identidade humana e o microservico emite seu proprio token de sessao para autorizar as rotas da aplicacao.

As rotas de health continuam publicas:

- `GET /api/health/live`
- `GET /api/health/ready`

Todas as demais rotas devem exigir token emitido pelo proprio microservico.

## Estado atual

Hoje existem dois modelos separados:

- Rotas operacionais (`/api/events`, `/api/calendar-view`, `/api/sync-status`, `/api/sync*`) usam `operational.auth` e validam sessoes locais opacas.
- Rotas administrativas (`/api/admin/*`) ja validam login humano Entra em `POST /api/admin/auth/entra-login` e depois usam sessao propria opaca em `admin_sessions`.

O segundo modelo e a base mais alinhada com o objetivo: Microsoft confirma a identidade, o microservico decide permissoes e emite o token usado nas chamadas seguintes.

## Modelo alvo

Fluxo proposto:

1. O usuario autentica no Microsoft Entra ID pela aplicacao cliente.
2. O backend da aplicacao cliente envia ao microservico o token interativo do usuario em `POST /api/auth/entra-login`.
3. O microservico valida assinatura, issuer, audience, tenant, expiracao e claims minimas.
4. O microservico localiza ou valida a conta em `calendar_accounts` usando email, tenant e object id.
5. O microservico calcula permissoes e escopo de calendario no banco.
6. O microservico emite token proprio de sessao.
7. O backend consumidor chama as rotas do calendario com `Authorization: Bearer <token_do_microservico>`.
8. Cada rota resolve o usuario/sessao e aplica permissao por operacao e por recurso.

O token Microsoft nao deve ser usado diretamente para acessar `/api/events*`, `/api/calendar-view`, `/api/sync-status` ou `/api/sync*`.

## Rotas novas

Criar um grupo de autenticacao global fora de `/api/admin`:

```text
POST /api/auth/entra-login
POST /api/auth/refresh
POST /api/auth/logout
GET  /api/auth/me
```

Responsabilidades:

- `entra-login`: recebe token humano Entra, valida identidade e cria sessao local.
- `refresh`: troca uma sessao ainda valida, ou dentro de janela curta, por nova sessao.
- `logout`: revoga a sessao atual.
- `me`: retorna usuario, origem permitida, permissoes e escopo efetivo.

## Token do microservico

Preferencia inicial: token opaco persistido em banco, igual ao padrao atual do admin.

Motivos:

- revogacao simples;
- permissoes sempre refletem banco no proximo request;
- nao vaza escopo ou dados sensiveis no cliente;
- evita complexidade de assinar e rotacionar JWT proprio nesta fase.

Tabela sugerida: reutilizar ou generalizar `admin_sessions` para uma tabela nova `auth_sessions`.

Campos minimos:

```text
id
token_hash
subject_type
subject_id
calendar_account_id
source_system
auth_mode
issued_at
expires_at
revoked_at
last_seen_at
ip_address
user_agent
created_at
updated_at
```

O token bruto deve aparecer somente na resposta do login/refresh. Em banco, guardar apenas `hash('sha256', token)`.

## Identidade e permissao

Identidade do usuario:

- `entra_object_id`
- `entra_tenant_id`
- `owner_email`
- `display_name`
- `calendar_account_id`

Permissoes devem ser calculadas no servidor, nunca confiadas ao token Microsoft.

Tipos de acesso recomendados:

- `own_read_only`: le apenas a propria conta.
- `own_write`: le e altera eventos da propria conta.
- `team_read`: le contas da equipe.
- `team_write`: le e altera contas da equipe.
- `sector_read`: le contas do setor.
- `sector_write`: le e altera contas do setor.
- `calendar_global_access`: acesso operacional amplo.
- `sync_operator`: permissao explicita para sincronizacao.

O sistema pode reaproveitar `AdminCalendarAccessService` como referencia, mas a implementacao final deve ter nomes neutros, sem depender conceitualmente de "admin" para rotas operacionais.

## Source system

`source_system` continua util, mas nao deve ser identidade.

Uso correto:

- distinguir contrato funcional da chamada (`home_office` ou `calendar_global`);
- decidir valores padrao de `event_type` e `source_system`;
- aplicar restricoes de origem de evento.

Uso incorreto:

- aceitar `X-Source-System` como prova de quem esta chamando;
- liberar permissao somente porque o header diz `calendar_global`.

O `source_system` efetivo deve vir da sessao local ou ser validado contra a sessao. Se o cliente enviar `X-Source-System`, ele deve bater com o que a sessao permite.

## Middlewares alvo

Criar middlewares novos:

```text
app.auth
app.source:home_office,calendar_global
app.permission:events.read
app.operation:events.create
```

Responsabilidades:

- `app.auth`: valida token local, resolve usuario, conta e escopo.
- `app.source`: garante que a sessao pode operar como a origem solicitada.
- `app.permission`: valida permissao funcional ampla.
- `app.operation`: valida operacao especifica da rota.

As regras por recurso continuam nos handlers/services para evitar bypass por filtro de query string.

## Rotas operacionais no modelo alvo

Trocar o grupo atual:

```php
Route::middleware(['operational.auth', 'internal.origin', 'internal.rate_limit', 'internal.audit'])
```

Por algo equivalente a:

```php
Route::middleware(['app.auth', 'app.rate_limit', 'app.audit'])->group(function (): void {
    Route::middleware(['app.source:home_office,calendar_global'])->group(function (): void {
        Route::post('/events', CreateCalendarEventController::class)->middleware(['app.permission:events.write', 'app.operation:events.create']);
        Route::patch('/events/{eventId}', UpdateCalendarEventController::class)->middleware(['app.permission:events.write', 'app.operation:events.update']);
        Route::delete('/events/{eventId}', DeleteCalendarEventController::class)->middleware(['app.permission:events.write', 'app.operation:events.delete']);
        Route::get('/events', ListCalendarEventsController::class)->middleware(['app.permission:events.read', 'app.operation:events.read']);
        Route::get('/events/{eventId}', GetCalendarEventController::class)->middleware(['app.permission:events.read', 'app.operation:events.read']);
        Route::get('/calendar-view', GetCalendarViewController::class)->middleware(['app.permission:events.read', 'app.operation:events.read']);
    });
});
```

## Microsoft Graph

O access token Microsoft/Graph continua separado do token do microservico.

Regra:

- cliente chama o microservico com token do microservico;
- microservico chama Microsoft Graph no backend com credenciais ou tokens apropriados;
- token Graph nao deve ser devolvido ao cliente;
- token Graph nao deve substituir autorizacao interna.

## Compatibilidade e migracao

Fase 1: documentar e criar modelo novo sem remover M2M.

Fase 2: criar `POST /api/auth/entra-login`, sessao global e middleware `app.auth`.

Fase 3: adicionar testes para rotas operacionais usando token local.

Fase 4: permitir modo dual temporario:

- `AUTH_OPERATIONAL_DRIVER=local_session`
- `AUTH_OPERATIONAL_ALLOW_LEGACY_M2M=true`

Fase 5: migrar consumidores para trocar token humano por sessao local.

Fase 6: desabilitar M2M nas rotas operacionais.

Fase 7: manter M2M somente se houver necessidade real de jobs tecnicos sem usuario humano.

## Criterios de aceite

- Health continua publico.
- Todas as rotas de calendario sem token retornam `401`.
- Token Microsoft humano valido gera sessao local.
- Token Microsoft invalido, expirado, issuer errado ou audience errada retorna `401`.
- Usuario sem `calendar_account` ativa nao acessa rotas operacionais.
- Usuario de propria conta nao consegue listar, ler, alterar ou deletar eventos de outra conta.
- Usuario de equipe/setor so ve contas dentro do seu escopo.
- Usuario global ve todos os eventos permitidos.
- `X-Source-System` nao amplia permissao.
- Refresh revoga ou rotaciona a sessao anterior.
- Logout revoga a sessao.
- Logs e auditoria nao persistem token bruto.

## Fora do escopo inicial

- Consentimento incremental para Graph por usuario.
- Guardar refresh token Microsoft.
- Trocar sessao opaca por JWT proprio assinado.
- Remover imediatamente todas as tabelas/configuracoes de consumers M2M.
- Transformar o painel admin em outra aplicacao.
