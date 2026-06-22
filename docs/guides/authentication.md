# Autenticacao operacional e administrativa

## Modelo atual

As rotas operacionais nao dependem de Microsoft Entra ID M2M (`client_credentials`).

O microservico emite seu proprio token opaco para integracoes confiaveis. O fluxo principal para Home Office e Calendar Global e:

1. A integracao usa credencial local do microservico (`credential_id + client_secret`).
2. A integracao chama `POST /api/auth/token`.
3. O microservico valida a credencial local, que tem secret salvo apenas como hash.
4. Para acoes humanas, o microservico valida tambem o token Microsoft/Entra do usuario em `user_assertion`.
5. O microservico emite token opaco em `auth_sessions`.
6. A integracao chama as rotas operacionais com `Authorization: Bearer <token_do_microservico>`.
7. O backend valida token, source system, scopes, operations e grants.

`X-Source-System` continua sendo contexto contratual, mas nao e identidade.

Permissoes de lideres/operadores nao devem ser diferentes por natureza entre Home Office e Calendar Global. Ambas as aplicacoes podem receber grants equivalentes para `POST`, update e delete em calendarios de terceiros. A autorizacao vem do microservico, nao do nome da aplicacao.

O fluxo de integracao de terceiros esta detalhado em
`docs/integrations/user-token-flow.md`. Melhorias futuras ficam somente em
`docs/BACKLOG.md`.

## Estado atual validado

As rotas operacionais ja aceitam token local do microservico:

- `GET /api/events`;
- `GET /api/events/{eventId}`;
- `POST /api/events`;
- `PATCH /api/events/{eventId}`;
- `DELETE /api/events/{eventId}`;
- `POST /api/events/{eventId}/respond`;
- `POST /api/events/{eventId}/cancel`;
- `POST /api/events/{eventId}/forward`;
- `GET /api/events/{eventId}/telemetry`;
- `GET /api/calendar-view`;
- `GET /api/sync-status`;
- `DELETE /api/sync/accounts/{calendarAccountId}`;
- `POST /api/sync/accounts/{calendarAccountId}/full`;
- `POST /api/sync/accounts/{calendarAccountId}/incremental`;
- `POST /api/sync/accounts/{calendarAccountId}/range`;
- `POST /api/sync/accounts/{calendarAccountId}/recover`;
- `POST /api/sync/jobs/{syncJobId}/reprocess`.

Estado validado: token local `trusted_application_user` funciona em leitura, escrita principal, acoes Graph, telemetry e sync administrativo. JWT Entra M2M de consumidor e rejeitado como `APP_SESSION_TOKEN_INVALID`.

## Fundacao local ja disponivel

A base de credenciais e sessoes locais substitui definitivamente `internal.auth` nas rotas operacionais.

Variaveis:

```env
APP_AUTH_ENABLED=true
APP_AUTH_DRIVER=local_session
APP_AUTH_SESSION_TTL_MINUTES=480
APP_AUTH_REFRESH_GRACE_MINUTES=15
APP_AUTH_SERVICE_SECRET_PEPPER=
APP_AUTH_TOKEN_BYTES=48
```

Comandos:

```bash
php artisan auth:service-credentials:create calendar_global --json
php artisan auth:service-credentials:list
php artisan auth:service-credentials:revoke <credential_id> --reason=rotation
php artisan auth:sessions:list
```

O secret gerado aparece apenas na criacao. `list` exibe somente `secret_hint`.

## `POST /api/auth/token`

Rota alvo para emitir token operacional do microservico.

Grants:

- `trusted_application`: funcional nesta fase; valida somente a aplicacao confiavel por credencial local.
- `trusted_application_user`: funcional; valida aplicacao confiavel e identidade Microsoft/Entra do lider/operador.

O alias legado de login tecnico foi removido. Use sempre `POST /api/auth/token` com `grant_type=trusted_application`.

Request:

```json
{
  "grant_type": "trusted_application",
  "credential_id": "home_office-xxxxxxxxxxxxxxxx",
  "client_secret": "__SECRET_EXIBIDO_APENAS_NA_CRIACAO__",
  "source_system": "home_office"
}
```

Response 200:

```json
{
  "success": true,
  "data": {
    "token": "__TOKEN_OPACO_DO_MICROSSERVICO__",
    "token_type": "Bearer",
    "expires_at": "2026-06-05T01:00:00Z",
    "refresh_expires_at": "2026-06-05T01:15:00Z",
    "auth_mode": "trusted_application",
    "consumer": {
      "consumer_id": "home_office",
      "display_name": "Home Office",
      "source_system": "home_office"
    },
    "permissions": ["events.create", "events.read", "events.update", "events.delete"],
    "scopes": ["events.read", "events.write"],
    "operations": ["events.create", "events.read", "events.update", "events.delete"]
  }
}
```

O token local e aceito nas rotas de leitura (`GET /api/events`, `GET /api/events/{eventId}`, `GET /api/calendar-view` e `GET /api/sync-status`), nas escritas principais (`POST /api/events`, `PATCH /api/events/{eventId}`, `DELETE /api/events/{eventId}`), nas acoes Graph (`POST /api/events/{eventId}/respond`, `/cancel`, `/forward`), em `GET /api/events/{eventId}/telemetry` e nas rotas administrativas `/api/sync*`. Em `/api/sync*`, `trusted_application_user` precisa de perfil com escrita sobre a conta alvo; `trusted_application` tecnico local fica bloqueado por padrao.

### Grant principal: `trusted_application_user`

Este e o fluxo correto para acoes que dependem da permissao de um lider/usuario:

```json
{
  "grant_type": "trusted_application_user",
  "credential_id": "home_office-xxxxxxxxxxxxxxxx",
  "client_secret": "__SECRET_DA_INTEGRACAO__",
  "source_system": "home_office",
  "user_assertion": {
    "provider": "microsoft_entra",
    "token_type": "id_token",
    "token": "__TOKEN_MICROSOFT_DO_USUARIO__"
  },
  "context": {
    "application_user_id": "123",
    "request_origin": "schedule_change"
  }
}
```

O microservico valida assinatura, issuer, tenant, audience, `exp`, `nbf`, `oid` e email/upn/preferred_username, resolve a `calendar_account` por `entra_object_id + entra_tenant_id` ou email normalizado e deriva permissoes pelo perfil configurado no painel. `panel_access_enabled` continua sendo controle do painel admin e nao bloqueia este login operacional.

Response 200:

```json
{
  "success": true,
  "data": {
    "token": "__TOKEN_OPACO_DO_MICROSSERVICO__",
    "token_type": "Bearer",
    "auth_mode": "trusted_application_user",
    "application": {
      "consumer_id": "home_office",
      "display_name": "Home Office",
      "source_system": "home_office"
    },
    "user": {
      "calendar_account_id": "00000000-0000-0000-0000-000000000000",
      "email": "lider@example.com",
      "calendar_access_profile": "own_write_team_sector_write"
    },
    "permissions": ["calendar.events.read.own", "calendar.events.write.team"],
    "scopes": ["events.read", "events.write"],
    "operations": ["events.read", "events.create", "events.update", "events.delete"]
  }
}
```

## Ciclo de sessao operacional local

Depois de `/api/auth/token`, a integracao deve guardar o token opaco ate `expires_at` e usar o secret local apenas para novo login quando necessario. O secret nao deve ser enviado em cada request.

Cada login inicia uma cadeia de sessao com `session_chain_id` e `absolute_expires_at`. O refresh rotaciona o token dentro da mesma cadeia, mas nunca estende `absolute_expires_at`. Ao atingir esse limite, o consumidor deve obter uma nova assercao Entra para `trusted_application_user` e chamar `/api/auth/token` novamente. Os limites padrao sao 8 horas para sessao humana e 24 horas para sessao tecnica.

Rotas implementadas:

```http
GET  /api/auth/me
POST /api/auth/refresh
POST /api/auth/logout
```

Uso:

1. `POST /api/auth/token` com `grant_type`, `credential_id`, `client_secret` e `source_system`.
2. Guardar o `token` retornado em storage seguro do backend consumidor.
3. Usar `Authorization: Bearer <token>` em `/api/auth/me`, `/api/auth/refresh` e `/api/auth/logout`.
4. Antes de `refresh_expires_at`, chamar `POST /api/auth/refresh`.
5. Substituir o token antigo pelo novo token retornado; o token antigo e revogado.
6. Chamar `POST /api/auth/logout` para revogar somente a sessao atual.

O refresh e atomico: somente a primeira tentativa com o token antigo pode gerar uma nova sessao. Durante o refresh, o microservico recarrega o consumer e, para sessao humana, revalida a `calendar_account`, o perfil e as permissoes atuais.

Erros relevantes:

- `APP_SESSION_ABSOLUTE_EXPIRED`: realizar novo `/api/auth/token`;
- `APP_SESSION_ACTOR_DISABLED`: encerrar a sessao operacional;
- `APP_SESSION_ACTOR_PROFILE_MISSING`: encerrar a sessao operacional;
- `APP_AUTH_RATE_LIMIT_EXCEEDED`: respeitar `Retry-After`;
- `APP_AUTH_ENTRA_UNAVAILABLE`: tentar novamente sem reutilizar indefinidamente uma assercao expirada.

`GET /api/auth/me` retorna consumer, source, permissions/scopes/operations e timestamps da sessao, sem token ou hashes.

Variaveis de hardening:

```env
APP_AUTH_USER_SESSION_ABSOLUTE_TTL_MINUTES=480
APP_AUTH_SERVICE_SESSION_ABSOLUTE_TTL_MINUTES=1440
APP_AUTH_LAST_SEEN_UPDATE_INTERVAL_SECONDS=300
APP_AUTH_LOGIN_RATE_LIMIT_PER_MINUTE=20
APP_AUTH_LOGIN_RATE_LIMIT_DECAY_SECONDS=60
APP_AUTH_REFRESH_RATE_LIMIT_PER_MINUTE=60
APP_AUTH_REFRESH_RATE_LIMIT_DECAY_SECONDS=60
```

Limpeza operacional:

```powershell
docker compose exec -T app php artisan auth:sessions:prune --retention-days=30 --dry-run
docker compose exec -T app php artisan auth:sessions:prune --retention-days=30 --apply
```

## Modelo operacional atual

Rotas operacionais aceitam somente tokens opacos emitidos por `POST /api/auth/token`. O grant `trusted_application_user` valida uma assercao humana Entra e deriva permissoes do perfil da `calendar_account`; o grant `trusted_application` representa integracao tecnica e permanece restrito pelas politicas locais. JWT Entra M2M de consumidor, bearer fixo e assinatura estatica nao fazem parte do pipeline operacional.

## Autenticacao administrativa humana

O painel administrativo usa um fluxo separado do server-to-server. Nao reutilize `client_credentials` no navegador.

Fluxo:

1. O usuario humano clica em "Entrar com Microsoft" no frontend admin.
2. A SPA usa MSAL contra o App Registration administrativo.
3. O frontend envia o access token interativo para `POST /api/admin/auth/entra-login`.
4. O backend valida assinatura JWKS, `iss`, `aud`, `tid`, `exp`, `nbf` e claims `oid`, `tid`, `preferred_username`/`email` e `name`.
5. O backend localiza `calendar_accounts.owner_email` pelo email do token, verifica `panel_access_enabled=true`, `panel_access_status=active` e perfil de calendario existente, carrega permissoes atuais da conta e cria uma sessao em `admin_sessions`.
6. O frontend passa a usar somente o token opaco da sessao admin em `Authorization: Bearer <admin_session_token>`.

O token Entra bruto nao e salvo. O banco guarda apenas `token_hash` SHA-256, validade, revogacao, IP e user agent.

O painel tambem aceita login local/bootstrap por `admin_users.password_hash`. Esse fluxo e tecnico/emergencial, usa as mesmas tabelas de sessao, roles e permissoes, sem representar usuarios Outlook.

Variaveis:

```env
ADMIN_AUTH_DRIVER=entra
ADMIN_ENTRA_TENANT_ID=00000000-0000-0000-0000-000000000000
ADMIN_ENTRA_CLIENT_ID=00000000-0000-0000-0000-000000000000
ADMIN_ENTRA_EXPECTED_AUDIENCE=00000000-0000-0000-0000-000000000000
ADMIN_ENTRA_JWKS_CACHE_SECONDS=3600
ADMIN_SESSION_TTL_MINUTES=480
ADMIN_SESSION_REFRESH_GRACE_MINUTES=15
ADMIN_BOOTSTRAP_ENABLED=true
ADMIN_ENTRA_AUTO_PROVISION_ENABLED=false
ADMIN_ENTRA_AUTO_PROVISION_REQUIRE_CALENDAR_ACCOUNT=true
ADMIN_ENTRA_AUTO_PROVISION_DEFAULT_ROLE=operations_viewer
ADMIN_ENTRA_AUTO_PROVISION_DEFAULT_CALENDAR_PROFILE=own_read_only
ADMIN_ENTRA_AUTO_PROVISION_ALLOWED_DOMAINS=secullum.com.br
ADMIN_ENTRA_AUTO_PROVISION_ALLOWED_GROUP_IDS=
```

Login Entra humano nao cria `admin_user` duplicado para cada Outlook. A conta precisa existir em `calendar_accounts.owner_email`, estar com `panel_access_enabled=true`, `panel_access_status=active` e possuir perfil de calendario. `calendar_accounts` sao os usuarios/contas Outlook reais; `admin_users` ficam para bootstrap/local. Roles tecnicas como `platform_admin` nao sao perfis de calendario; `own_write_team_read` e um perfil funcional de propria escrita + equipe leitura, e `global_read_write` e o perfil funcional para operacao global de calendario.

Bootstrap inicial:

```powershell
php artisan admin:sync-roles
php artisan admin:bootstrap-user --email=admin@empresa.com --name="Admin Empresa" --password="<senha-forte>" --role=platform_admin --active=1
php artisan admin:list-users
```

O bootstrap por email/senha continua como primeira carga/emergencia quando `ADMIN_BOOTSTRAP_ENABLED=true`; ele tambem cria sessao persistida e revogavel. A renovacao usa `POST /api/admin/auth/refresh`: o frontend tenta renovar antes da expiracao e limpa a sessao se a renovacao falhar. Para sessoes Entra de Conta Outlook, refresh tambem revalida a conta e o perfil atuais; se o acesso foi desabilitado ou o perfil removido, a sessao nao e renovada.

Se `admin_users.must_change_password=true`, o backend permite apenas `GET /api/admin/auth/me`, `POST /api/admin/auth/change-password`, `POST /api/admin/auth/logout` e refresh. As demais rotas admin retornam `403` com codigo `PASSWORD_CHANGE_REQUIRED`. A troca de senha exige senha atual correta, senha nova forte, confirmacao, impede reutilizar a senha atual, limpa a flag e revoga outras sessoes do mesmo usuario.

`X-Source-System` pode continuar sendo enviado como contexto contratual, mas nao e identidade. A identidade vem somente do JWT validado.

`X-Request-Signature`, bearer token fixo, `access_tokens` e `signing_secrets` sao legados e nao fazem parte do pipeline funcional de autenticacao.

## Configuracao do Microservico

Consumers, scopes, operations e grants ficam em banco. INTERNAL_AUTH_CONSUMERS_JSON existe somente como bootstrap para os comandos de sincronizacao; credenciais locais sao criadas e rotacionadas pelos comandos uth:service-credentials:*.

## Governanca Persistida de Consumers

O cadastro runtime fica nas tabelas:

- `api_consumers`: identidade logica, `entra_app_id`, `source_system`, status e `allow_all_accounts`;
- `api_consumer_scopes`: scopes aceitos por middleware de rota;
- `api_consumer_operations`: operacoes de dominio aceitas pelo `ConsumerAuthorizationService`;
- `api_consumer_grants`: grants por `owner_email`, `team_code`, `sector_code` e `event_source`.

A autenticacao local resolve o consumer pela credencial persistida e usa exclusivamente scopes, operations e grants do banco.

Para sincronizar o bootstrap config com o banco:

```powershell
docker compose exec -T app php artisan consumers:sync-from-config --dry-run
docker compose exec -T app php artisan consumers:sync-from-config --apply
```

Comandos de apoio:

```powershell
docker compose exec -T app php artisan consumers:list
docker compose exec -T app php artisan consumers:show calendar_global
```

`--apply` e idempotente e grava auditoria em `audit_logs` para criacao/atualizacao de consumers e grants. Secrets locais sao armazenados somente como hash; tokens de sessao tambem sao armazenados somente como hash.

Primeira carga recomendada:

1. Configure os consumers iniciais em `INTERNAL_AUTH_CONSUMERS_JSON`.
2. Execute `php artisan migrate --force`.
3. Execute `php artisan consumers:sync-from-config --dry-run` e confirme `consumers_read > 0`.
4. Execute `php artisan consumers:sync-from-config --apply`.
5. Execute `php artisan consumers:list` e `php artisan consumers:show <consumer_id>`.

Se o comando informar campo ausente, ajuste o bloco indicado. O formato minimo esperado e:

```json
{"consumer_id":"external_partner","entra_app_id":"00000000-0000-0000-0000-000000000000","source_system":"external_partner","enabled":true,"scopes":["events.read"],"allow_all_accounts":false,"allowed_owner_emails":[],"allowed_team_codes":[],"allowed_sector_codes":[],"allowed_event_sources":["external_partner"],"allowed_operations":["events.read"]}
```

## Chamar a API

1. Obtenha um token opaco em POST /api/auth/token.
2. Envie Authorization: Bearer <token> e X-Source-System nas rotas operacionais.
3. Nao use token Microsoft Graph, token admin ou JWT Entra M2M como token operacional.

## Autorizacao por Recurso

Autenticacao e autorizacao sao camadas separadas:

- a sessao local prova quem chamou;
- as tabelas `api_consumers`, `api_consumer_scopes`, `api_consumer_operations` e `api_consumer_grants` definem o que esse consumidor pode fazer;
- `INTERNAL_AUTH_CONSUMERS_JSON` e somente bootstrap/fallback quando o consumer ainda nao existe no banco;
- `ConsumerAuthorizationService` aplica grants de owner, conta, equipe, setor, origem e operacao.

Campos de grant:

```json
{
  "allow_all_accounts": false,
  "allowed_owner_emails": ["user@example.com"],
  "allowed_team_codes": ["team-group-id"],
  "allowed_sector_codes": ["sector-group-id"],
  "allowed_event_sources": ["calendar_global"],
  "allowed_operations": ["events.create", "events.read", "events.update", "events.delete"]
}
```

Quando `allow_all_accounts=false`, o acesso e negado por padrao. O microservico nao confia em filtros enviados pelo caller como prova de autorizacao.

Nas rotas de listagem (`GET /api/events`, `GET /api/calendar-view` e `GET /api/sync-status`), os grants do consumer sao aplicados automaticamente mesmo que o caller nao envie filtros. Filtros de query string apenas restringem mais o resultado; eles nunca ampliam o escopo autorizado. Um consumer sem grants e com `allow_all_accounts=false` recebe listas vazias.

## Tabela Rota x Scope x Consumidor

| Rota | Metodo | Scope | Consumidores |
| --- | --- | --- | --- |
| `/api/events` | `POST` | `events.write` | Qualquer integracao/ator com grant |
| `/api/events/{eventId}` | `PATCH` | `events.write` | Qualquer integracao/ator com grant |
| `/api/events/{eventId}` | `DELETE` | `events.write` | Qualquer integracao/ator com grant |
| `/api/events` | `GET` | `events.read` | Qualquer integracao/ator com grant |
| `/api/events/{eventId}` | `GET` | `events.read` | Qualquer integracao/ator com grant |
| `/api/events/{eventId}/telemetry` | `GET` | `sync.read` + `telemetry.read` | Qualquer integracao/ator com grant |
| `/api/events/{eventId}/respond` | `POST` | `events.respond` | Qualquer integracao/ator com grant e evento elegivel |
| `/api/events/{eventId}/cancel` | `POST` | `events.cancel` | Qualquer integracao/ator com grant e evento elegivel |
| `/api/events/{eventId}/forward` | `POST` | `events.forward` | Qualquer integracao/ator com grant e evento elegivel |
| `/api/calendar-view` | `GET` | `events.read` | Qualquer integracao/ator com grant |
| `/api/sync-status` | `GET` | `sync.read` | Qualquer integracao/ator com grant |
| `/api/sync/accounts/{id}/range` | `POST` | `sync.admin` | Qualquer integracao/ator com grant |

## Erros de Autenticacao

- 401 INTERNAL_AUTHENTICATION_REQUIRED: header Authorization ausente ou malformado.
- 401 APP_SESSION_TOKEN_INVALID: token operacional desconhecido, incluindo JWT Entra M2M.
- 401 APP_SESSION_EXPIRED: sessao operacional expirada.
- 401 APP_SESSION_REVOKED: sessao operacional revogada.
- 403 APP_AUTH_SOURCE_SYSTEM_MISMATCH: X-Source-System diverge da sessao.

## Teste Local no Docker

1. Rode migrations e sincronize os consumers.
2. Crie uma credencial local com php artisan auth:service-credentials:create <consumer> --json.
3. Obtenha token em POST /api/auth/token e use-o nas rotas operacionais.

## Impacto no Home Office e Calendar Global

Home Office e Calendar Global usam credenciais locais no backend para obter token opaco em POST /api/auth/token. Para operacoes humanas, usam `trusted_application_user`; `source_system` permanece contexto/auditoria e nao define permissao.
