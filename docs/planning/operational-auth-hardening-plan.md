# Plano de hardening da autenticacao operacional

> Status em 2026-06-06: executado. Suite completa: 424 testes e 2.565 assertions. Migration, OpenAPI, build frontend, prune e smoke tecnico aprovados. Smoke humano Entra permanece interativo.

## Objetivo

Corrigir os riscos identificados na autenticacao operacional antes dos commits de fechamento da feature, preservando o modelo atual:

- o microservico emite tokens opacos;
- `trusted_application_user` representa aplicacao confiavel em nome de usuario humano;
- `trusted_application` representa automacao tecnica sem usuario;
- `credential_id` e `client_secret` permanecem somente no backend consumidor;
- autorizacao humana continua derivada de `calendar_access_profile_id`;
- `source_system` continua sendo contexto e auditoria, nao fronteira de permissao;
- autenticacao administrativa permanece separada.

Este trabalho e um hardening focado. Nao deve reescrever toda a feature nem alterar o contrato principal de `/api/auth/token`.

## Resultado esperado

Ao concluir:

1. uma sessao antiga podera ser rotacionada somente uma vez;
2. uma cadeia de refresh tera duracao maxima absoluta;
3. refresh revalidara o estado e as permissoes atuais do ator;
4. endpoints de autenticacao estarao protegidos contra abuso;
5. requests autenticados nao gerarao escrita desnecessaria em toda chamada;
6. indisponibilidade do Entra retornara erro controlado;
7. sessoes antigas terao politica de limpeza;
8. migrations nao criarao indices redundantes;
9. contratos, testes e documentacao permanecerao alinhados.

## Priorizacao

### Bloqueadores do commit principal

- refresh atomico e seguro contra concorrencia;
- expiracao absoluta da cadeia de sessao;
- revalidacao de ator e permissoes no refresh;
- rate limit dedicado para login e refresh;
- testes de regressao desses comportamentos.

### Recomendados antes do commit principal

- reduzir frequencia de escrita de `last_seen_at`;
- tratar falha de transporte/JWKS Entra como erro controlado;
- remover indices redundantes da migration ainda nao consolidada;
- documentar novos contratos e variaveis.

### Podem ser commit operacional separado

- comando e agendamento de limpeza de sessoes;
- metricas e alertas adicionais;
- melhoria futura para access token delegado dedicado ao microservico.

## Decisoes tecnicas

### 1. Rotacao atomica de sessao

Criar `OperationalSessionRefreshService` como unico responsavel por refresh.

Responsabilidades:

- iniciar transacao;
- localizar a sessao pelo hash com `lockForUpdate()`;
- validar revogacao, janela de refresh, consumer e ator;
- recalcular permissoes atuais;
- revogar a sessao anterior;
- emitir a nova sessao;
- registrar auditoria;
- finalizar a transacao.

O controller deve apenas traduzir request, resultado e erros HTTP.

Comportamento concorrente esperado:

- primeira chamada de refresh retorna `200`;
- chamadas simultaneas seguintes com o token antigo retornam `401 APP_SESSION_REVOKED`;
- somente uma nova sessao valida e criada.

### 2. Expiracao absoluta da cadeia

Adicionar em `auth_sessions`:

```text
session_chain_id UUID
absolute_expires_at timestampTz
parent_session_id UUID nullable
```

Semantica:

- `/api/auth/token` inicia uma cadeia;
- `session_chain_id` recebe o id da primeira sessao ou um UUID proprio;
- `absolute_expires_at` e definido somente no login inicial;
- refresh herda `session_chain_id` e `absolute_expires_at`;
- refresh nunca estende `absolute_expires_at`;
- quando o limite absoluto for atingido, a aplicacao externa deve obter nova assercao Entra e chamar `/api/auth/token`.

Configuracao proposta:

```env
APP_AUTH_USER_SESSION_ABSOLUTE_TTL_MINUTES=480
APP_AUTH_SERVICE_SESSION_ABSOLUTE_TTL_MINUTES=1440
```

Decisao inicial:

- `trusted_application_user`: 8 horas;
- `trusted_application`: 24 horas;
- valores configuraveis por ambiente;
- nenhum modo permite refresh infinito.

O TTL normal do token continua sendo controlado por `APP_AUTH_SESSION_TTL_MINUTES`. O limite absoluto controla a duracao maxima de toda a cadeia.

### 3. Revalidacao no refresh

Refresh nao deve copiar cegamente o snapshot antigo.

Para `trusted_application_user`, revalidar:

- `calendar_account` existe;
- `sync_enabled=true`;
- conta nao esta excluida;
- conta ainda possui perfil;
- perfil atual e usado para recalcular permissions, scopes e operations;
- consumer continua habilitado.

Para `trusted_application`, revalidar:

- consumer continua habilitado;
- scopes e operations atuais do consumer;
- grants e politicas atuais aplicaveis.

Nao exigir nova assercao Entra em cada refresh dentro do limite absoluto. Ao atingir o limite absoluto, exigir novo `/api/auth/token` com Entra para sessoes humanas.

### 4. Rate limit de autenticacao

Criar middleware/servico dedicado para endpoints de autenticacao, separado do limiter das rotas operacionais autenticadas.

Rotas protegidas:

- `POST /api/auth/token`;
- `POST /api/auth/service-login`;
- `POST /api/auth/refresh`.

Chaves propostas:

```text
auth-login:{hash_ip}:{hash_credential_hint}
auth-refresh:{hash_ip}:{hash_token_prefix}
```

Nunca incluir secret ou token bruto nas chaves, logs ou respostas.

Configuracao proposta:

```env
APP_AUTH_LOGIN_RATE_LIMIT_PER_MINUTE=20
APP_AUTH_LOGIN_RATE_LIMIT_DECAY_SECONDS=60
APP_AUTH_REFRESH_RATE_LIMIT_PER_MINUTE=60
APP_AUTH_REFRESH_RATE_LIMIT_DECAY_SECONDS=60
```

Comportamento:

- responder `429`;
- enviar `Retry-After`;
- registrar auditoria sanitizada;
- nao revelar se o `credential_id` existe.

### 5. Atualizacao controlada de `last_seen_at`

Adicionar:

```env
APP_AUTH_LAST_SEEN_UPDATE_INTERVAL_SECONDS=300
```

Atualizar `last_seen_at` somente quando estiver nulo ou mais antigo que o intervalo configurado.

Objetivo:

- evitar `UPDATE auth_sessions` em toda leitura;
- manter precisao operacional suficiente;
- reduzir contencao e volume de WAL no PostgreSQL.

### 6. Falhas controladas do Entra

O validador deve diferenciar:

- token invalido do usuario: `401`;
- configuracao local invalida: erro operacional controlado;
- indisponibilidade/timeout de JWKS Microsoft: `503 APP_AUTH_ENTRA_UNAVAILABLE`.

Capturar falhas de transporte HTTP sem expor URL interna, stack trace ou token.

Manter cache JWKS existente. Como melhoria futura, avaliar uma tentativa unica de atualizar o JWKS quando o `kid` nao for encontrado no cache.

### 7. Limpeza de sessoes

Criar comando:

```bash
php artisan auth:sessions:prune --retention-days=30 --dry-run
php artisan auth:sessions:prune --retention-days=30 --apply
```

Politica:

- remover sessoes revogadas ou com `absolute_expires_at`/`refresh_expires_at` anteriores ao periodo de retencao;
- nunca remover sessoes ativas;
- `--dry-run` como padrao seguro;
- retornar contagens, nunca tokens ou hashes.

Agendar apenas apos validacao do comando:

```text
daily
withoutOverlapping
```

### 8. Ajustes de banco

Como a migration operacional ainda faz parte do conjunto nao commitado, ajustar nela:

- remover indices redundantes de `credential_id` e `token_hash`, pois `unique()` ja cria indice no PostgreSQL;
- adicionar `session_chain_id`, `absolute_expires_at` e `parent_session_id`;
- indexar `session_chain_id`;
- indexar `absolute_expires_at`;
- avaliar indice composto para prune:

```text
(revoked_at, refresh_expires_at)
```

Evitar alterar migrations antigas ja publicadas fora deste conjunto.

## Estrutura de codigo proposta

### Novos componentes

```text
app/Application/Auth/Services/OperationalSessionRefreshService.php
app/Application/Auth/Services/OperationalActorRevalidationService.php
app/Application/Auth/Services/AuthEndpointRateLimiter.php
app/Http/Middleware/ApplyAuthEndpointRateLimit.php
```

Responsabilidades:

- `OperationalSessionRefreshService`: transacao e rotacao;
- `OperationalActorRevalidationService`: revalidar consumer, conta e permissoes;
- `AuthEndpointRateLimiter`: criar chaves sanitizadas e aplicar limites;
- `ApplyAuthEndpointRateLimit`: integrar limiter nas rotas HTTP.

### Componentes a ajustar

```text
app/Http/Controllers/Auth/AppSessionController.php
app/Application/Auth/Services/AuthSessionTokenService.php
app/Application/Auth/Services/AuthSessionResolver.php
app/Infrastructure/Security/AppEntraUserTokenValidator.php
database/migrations/2026_06_04_120000_create_operational_auth_tables.php
config/app_auth.php
routes/api.php
routes/console.php
```

### Limites de responsabilidade

- controller nao deve controlar transacao de refresh;
- resolver deve autenticar uma sessao, nao decidir como rotaciona-la;
- refresh service deve ser o unico ponto de rotacao;
- actor revalidation service deve centralizar revalidacao de permissao;
- Entra validator deve validar identidade, nao criar sessao;
- limiter nao deve conhecer secrets brutos.

## Contratos HTTP

### `/api/auth/token`

Manter payload e resposta atuais.

Adicionar comportamento:

- `429` quando exceder limite;
- `503 APP_AUTH_ENTRA_UNAVAILABLE` quando o login humano nao puder validar JWKS por indisponibilidade externa.

### `/api/auth/refresh`

Manter bearer token atual.

Adicionar erros:

```text
APP_SESSION_ABSOLUTE_EXPIRED
APP_SESSION_ACTOR_DISABLED
APP_SESSION_ACTOR_PROFILE_MISSING
APP_SESSION_REVOKED
```

O cliente deve:

- substituir o token antigo somente depois de resposta `200`;
- ao receber expiração absoluta, obter nova assercao Entra e chamar `/api/auth/token`;
- ao receber ator desabilitado/sem perfil, encerrar a sessao operacional.

### `/api/auth/me`

Manter contrato atual. Avaliar incluir:

```text
session.absolute_expires_at
session.session_chain_id
```

Nao retornar token, token hash, secret ou secret hash.

## Estrategia de implementacao

### Fase 0: baseline

- congelar contrato atual em testes;
- registrar resultado da suite completa;
- validar migrations e OpenAPI;
- nao iniciar refatoracao sem baseline verde.

### Fase 1: modelo de sessao e emissao

- adicionar campos da cadeia;
- ajustar `AuthSession` DTO;
- ajustar emissao inicial;
- garantir heranca dos limites em refresh;
- adicionar testes de expiracao absoluta.

### Fase 2: refresh atomico e revalidacao

- criar actor revalidation service;
- criar refresh service transacional;
- simplificar controller;
- testar concorrencia, conta desabilitada, perfil removido e grants alterados.

### Fase 3: protecao e eficiencia

- adicionar rate limit;
- reduzir escrita de `last_seen_at`;
- tratar indisponibilidade Entra;
- adicionar testes de `429`, `Retry-After`, throttling e `503`.

### Fase 4: lifecycle operacional

- criar prune command;
- adicionar agendamento;
- testar dry-run e apply;
- revisar indices.

### Fase 5: contrato e homologacao

- atualizar OpenAPI;
- atualizar `.env.example`;
- atualizar guias de terceiros;
- executar smoke real de `trusted_application_user`;
- executar suite completa.

## Estrategia de testes

### Testes obrigatorios

Adicionar ou expandir:

```text
tests/Feature/AppSessionLifecycleTest.php
tests/Feature/AuthTokenGrantTest.php
tests/Feature/OperationalAuthFoundationTest.php
tests/Feature/OperationalAuthHardeningTest.php
```

Cenarios minimos:

- refresh simples rotaciona token;
- refresh concorrente gera apenas uma sessao nova;
- token antigo falha apos refresh;
- cadeia nao ultrapassa `absolute_expires_at`;
- refresh humano falha com conta desabilitada;
- refresh humano falha sem perfil;
- refresh humano recebe permissoes atuais depois de troca de perfil;
- refresh tecnico recebe grants atuais;
- login e refresh excedidos retornam `429` com `Retry-After`;
- chaves e auditoria nao contem secrets ou tokens;
- `last_seen_at` nao atualiza dentro do intervalo;
- `last_seen_at` atualiza apos o intervalo;
- timeout JWKS retorna `503` sanitizado;
- prune dry-run nao remove;
- prune apply remove apenas sessoes elegiveis.

### Validacao obrigatoria

```powershell
docker compose exec -T app php artisan migrate --pretend
docker compose exec -T app php artisan route:list --path=api/auth
docker compose exec -T app php artisan test tests/Feature/AuthTokenGrantTest.php tests/Feature/AppSessionLifecycleTest.php tests/Feature/OperationalAuthFoundationTest.php tests/Feature/ServiceLoginTest.php
docker compose exec -T app php artisan test
npx.cmd --yes @apidevtools/swagger-cli validate docs/deploy/openapi.yaml
git diff --check
```

## Estrategia de commits

Nao misturar todo o hardening em um unico commit.

Ordem sugerida:

1. `refactor(auth): make operational session refresh atomic`
2. `feat(auth): enforce absolute operational session lifetime`
3. `feat(auth): revalidate actor permissions during refresh`
4. `feat(auth): rate limit operational auth endpoints`
5. `perf(auth): throttle operational session last-seen writes`
6. `fix(auth): handle Entra JWKS availability failures`
7. `feat(auth): prune expired operational sessions`
8. `docs(auth): document operational session hardening`

Cada commit deve manter os testes direcionados verdes. A suite completa deve rodar antes do primeiro push e novamente antes da abertura do PR.

## Riscos da execucao

### Quebra de consumidores durante refresh

Mitigacao:

- manter payload e sucesso atuais;
- adicionar novos erros documentados;
- comunicar que expiracao absoluta exige novo `/api/auth/token`;
- testar Home Office e Calendar Global.

### Deadlock ou contencao no refresh

Mitigacao:

- transacao curta;
- `lockForUpdate()` somente na sessao antiga;
- nenhuma chamada externa ao Entra dentro da transacao;
- recalculo de permissao deve ocorrer de forma previsivel.

### Revogacao tardia de usuario

Mitigacao:

- revalidar conta e perfil no refresh;
- manter TTL normal limitado;
- opcionalmente adicionar revogacao ativa de sessoes operacionais ao alterar perfil em fase futura.

### Crescimento de auditoria por brute force

Mitigacao:

- rate limit antes de operacoes caras;
- auditoria sanitizada e agregavel;
- evitar registrar payload bruto.

## Fora de escopo

- substituir token opaco por JWT;
- unificar autenticacao operacional e administrativa;
- usar `source_system` como regra de permissao;
- mover autorizacao para Microsoft Entra;
- implementar Entra M2M `client_credentials`;
- criar refresh token Microsoft proprio;
- persistir token Entra bruto.

## Criterio de pronto

O hardening esta pronto para commit quando:

- todos os bloqueadores estao implementados;
- nao existe refresh concorrente duplicado;
- nenhuma cadeia pode ser renovada indefinidamente;
- refresh usa estado atual do ator;
- endpoints de auth possuem rate limit;
- nenhum token ou secret aparece em banco, auditoria ou logs;
- documentacao e OpenAPI descrevem os novos erros e limites;
- testes direcionados e suite completa passam no Docker;
- smoke real de `trusted_application_user` funciona com um sistema terceiro ou pela ferramenta de teste do painel.
