# Checklist de execucao: hardening da autenticacao operacional

> Status em 2026-06-06: implementacao concluida, validada e organizada em commits. O smoke interativo `trusted_application_user` foi adiado para a proxima semana.

Documento tecnico principal:

- `docs/planning/operational-auth-hardening-plan.md`

## Regra de execucao

- [x] Manter arquitetura de token opaco atual.
- [x] Nao alterar o contrato principal de `/api/auth/token`.
- [x] Nao misturar auth admin com auth operacional.
- [x] Nao persistir ou registrar token/secret bruto.
- [x] Nao usar `source_system` como fronteira de permissao.
- [x] Executar testes direcionados ao final de cada fase.
- [x] Executar suite completa antes dos commits finais.

## Fase 0: baseline

- [x] Registrar `git status --short`.
- [x] Executar testes direcionados atuais.
- [x] Executar suite completa no Docker.
- [x] Validar OpenAPI.
- [x] Validar `git diff --check`.
- [x] Registrar contratos atuais de `/api/auth/token`, `/api/auth/refresh`, `/api/auth/me` e `/api/auth/logout`.

Saida esperada:

- baseline verde e reproduzivel antes das alteracoes.

## Fase 1: cadeia e expiracao absoluta

### Banco

- [x] Adicionar `session_chain_id`.
- [x] Adicionar `parent_session_id`.
- [x] Adicionar `absolute_expires_at`.
- [x] Indexar `session_chain_id`.
- [x] Indexar `absolute_expires_at`.
- [x] Remover indice redundante de `credential_id`.
- [x] Remover indice redundante de `token_hash`.
- [x] Validar migration no PostgreSQL via Docker.

### Configuracao

- [x] Adicionar `APP_AUTH_USER_SESSION_ABSOLUTE_TTL_MINUTES`.
- [x] Adicionar `APP_AUTH_SERVICE_SESSION_ABSOLUTE_TTL_MINUTES`.
- [x] Atualizar `.env.example`.
- [x] Atualizar exemplos de producao relevantes.

### Emissao

- [x] Login inicial cria `session_chain_id`.
- [x] Login inicial define `absolute_expires_at`.
- [x] Refresh herda cadeia e limite absoluto.
- [x] Refresh nao estende limite absoluto.
- [x] `/api/auth/me` retorna `absolute_expires_at`.

### Testes

- [x] Sessao humana recebe limite absoluto.
- [x] Sessao tecnica recebe limite absoluto.
- [x] Refresh preserva limite absoluto.
- [x] Refresh apos limite absoluto retorna `APP_SESSION_ABSOLUTE_EXPIRED`.

## Fase 2: refresh atomico

### Estrutura

- [x] Criar `OperationalSessionRefreshService`.
- [x] Mover logica de refresh para o service.
- [x] Usar transacao.
- [x] Usar `lockForUpdate()` na sessao antiga.
- [x] Revogar antiga e criar nova na mesma transacao.
- [x] Registrar auditoria somente apos rotacao valida.
- [x] Simplificar `AppSessionController::refresh`.

### Testes

- [x] Refresh simples continua funcionando.
- [x] Token antigo e revogado.
- [x] Duas tentativas concorrentes nao geram duas sessoes validas. Validado via duas chamadas HTTP paralelas: exatamente um `200`, um `401 APP_SESSION_REVOKED` e novo token funcional.
- [x] Falha ao emitir nova sessao nao deixa estado parcialmente rotacionado.
- [x] Auditoria nao contem token ou hash.

## Fase 3: revalidacao de ator e permissoes

### Estrutura

- [x] Criar `OperationalActorRevalidationService`.
- [x] Revalidar consumer no refresh.
- [x] Recarregar scopes e operations atuais para `trusted_application`.
- [x] Revalidar `calendar_account` para `trusted_application_user`.
- [x] Revalidar `sync_enabled`.
- [x] Revalidar soft delete.
- [x] Revalidar perfil atual.
- [x] Recalcular permissions, scopes e operations atuais.
- [x] Retornar erros operacionais estaveis.

### Testes

- [x] Consumer desabilitado bloqueia refresh.
- [x] Conta desabilitada bloqueia refresh.
- [x] Conta removida bloqueia refresh.
- [x] Perfil removido bloqueia refresh.
- [x] Troca de perfil reduz permissoes no novo token.
- [x] Troca de perfil amplia permissoes somente conforme perfil atual.
- [x] Alteracao de grants tecnicos afeta novo token tecnico.

## Fase 4: rate limit de auth

### Estrutura

- [x] Criar `AuthEndpointRateLimiter`.
- [x] Criar middleware `ApplyAuthEndpointRateLimit`.
- [x] Registrar alias do middleware.
- [x] Aplicar em `/api/auth/token`.
- [x] Aplicar em `/api/auth/service-login`.
- [x] Aplicar em `/api/auth/refresh`.
- [x] Criar chaves sanitizadas.
- [x] Enviar `Retry-After`.
- [x] Auditar bloqueio sem payload bruto.

### Configuracao

- [x] Adicionar `APP_AUTH_LOGIN_RATE_LIMIT_PER_MINUTE`.
- [x] Adicionar `APP_AUTH_LOGIN_RATE_LIMIT_DECAY_SECONDS`.
- [x] Adicionar `APP_AUTH_REFRESH_RATE_LIMIT_PER_MINUTE`.
- [x] Adicionar `APP_AUTH_REFRESH_RATE_LIMIT_DECAY_SECONDS`.

### Testes

- [x] Login excedido retorna `429`.
- [x] Refresh excedido retorna `429`.
- [x] Resposta possui `Retry-After`.
- [x] Limiter nao revela existencia da credencial.
- [x] Cache key e auditoria nao contem secret/token bruto.
- [x] Limites de testes sao isolados.

## Fase 5: eficiencia de sessao

### Estrutura

- [x] Adicionar `APP_AUTH_LAST_SEEN_UPDATE_INTERVAL_SECONDS`.
- [x] Atualizar `last_seen_at` somente apos intervalo.
- [x] Evitar save quando atualizacao nao for necessaria.

### Testes

- [x] Request dentro do intervalo nao altera `last_seen_at`.
- [x] Request apos intervalo altera `last_seen_at`.
- [x] Comportamento nao altera autenticacao nem autorizacao.

## Fase 6: resiliencia Entra

### Estrutura

- [x] Capturar timeout/conexao na busca de JWKS.
- [x] Mapear indisponibilidade para `503 APP_AUTH_ENTRA_UNAVAILABLE`.
- [x] Manter token invalido como `401`.
- [x] Sanitizar erro externo.
- [x] Avaliar refresh unico do cache quando `kid` nao existir. Decisao: nao forcar refresh automatico por token invalido para evitar abuso de chamadas externas; manter TTL curto do cache e operacao controlada.

### Testes

- [x] Timeout JWKS retorna `503`.
- [x] Resposta nao expoe token, URL sensivel ou stack trace.
- [x] Token invalido continua retornando `401`.
- [x] JWKS valido em cache continua funcionando.

## Fase 7: limpeza de sessoes

### Estrutura

- [x] Criar `auth:sessions:prune`.
- [x] Implementar `--dry-run`.
- [x] Implementar `--apply`.
- [x] Implementar `--retention-days`.
- [x] Nao remover sessoes ativas.
- [x] Nao exibir token/hash.
- [x] Agendar diariamente e sem sobreposicao.

### Testes

- [x] Dry-run nao remove registros.
- [x] Apply remove sessoes elegiveis.
- [x] Apply preserva sessoes ativas.
- [x] Output e sanitizado.

## Fase 8: contratos e documentacao

- [x] Atualizar `docs/deploy/authentication.md`.
- [x] Atualizar `docs/deploy/third-party-user-token-flow.md`.
- [x] Atualizar `docs/deploy/security.md`.
- [x] Atualizar `docs/deploy/openapi.yaml`.
- [x] Documentar expiracao absoluta.
- [x] Documentar novos erros de refresh.
- [x] Documentar rate limits e `Retry-After`.
- [x] Documentar comportamento esperado do cliente externo.
- [x] Remover textos que impliquem refresh infinito.

## Fase 9: validacao final

### Comandos

- [x] `docker compose exec -T app php artisan migrate --pretend`
- [x] `docker compose exec -T app php artisan migrate --force`
- [x] `docker compose exec -T app php artisan route:list --path=api/auth`
- [x] `docker compose exec -T app php artisan test tests/Feature/AuthTokenGrantTest.php tests/Feature/AppSessionLifecycleTest.php tests/Feature/OperationalAuthFoundationTest.php tests/Feature/ServiceLoginTest.php`
- [x] `docker compose exec -T app php artisan test`
- [x] `npx.cmd --yes @apidevtools/swagger-cli validate docs/deploy/openapi.yaml`
- [x] `git diff --check`

### Smoke real

- Preparacao: emitir o token pelo painel em `security/operational-token-test`, confirmar que a conta autorizada exibida e `tymotheo.oliveira@secullum.com.br` e copiar o token.
- Execucao completa:

```powershell
.\scripts\smoke-user-token-calendar.ps1 `
  -ExpectedEmail "tymotheo.oliveira@secullum.com.br" `
  -SourceSystem calendar_global `
  -CopyRefreshedTokenToClipboard
```

- [ ] Emitir `trusted_application_user` com usuario Entra real.
- [ ] Chamar `/api/auth/me`.
- [ ] Chamar uma rota GET autorizada.
- [ ] Chamar uma rota POST autorizada.
- [ ] Executar refresh.
- [ ] Confirmar token antigo revogado.
- [ ] Confirmar novo token funcional.
- [ ] Confirmar que nenhuma resposta/log expõe secrets ou assercao Entra.

## Sequencia de commits

- [x] `feat(auth): implement operational token sessions`
- [x] `feat(admin): add operational token test tooling`
- [x] `docs(auth): document operational token flow and hardening`

## Gate para commit/push

- [x] Nenhum bloqueador aberto.
- [x] Nenhum teste de auth falhando.
- [x] Suite completa verde.
- [x] OpenAPI valida.
- [x] Migrations validadas no Docker/PostgreSQL.
- [ ] Smoke real aprovado.
- [x] Diff revisado sem secrets.
- [x] Commits separados e coerentes.
