# Autenticacao Externa OAuth2/JWT com Microsoft Entra ID

## Objetivo

Este documento descreve o modelo oficial de autenticacao server-to-server do Calendar Integration Service. O microservico e uma Resource API protegida por JWT Bearer emitido pelo Microsoft Entra ID no fluxo `client_credentials`.

O microservico nao emite tokens, nao faz refresh de tokens e nao usa segredo compartilhado no frontend. Sistemas consumidores devem obter o `access_token` diretamente no Microsoft Entra ID e chamar a API com `Authorization: Bearer <jwt>`.

## Modelo Obrigatorio

Fluxo oficial:

1. O sistema consumidor usa seu backend para pedir token ao Microsoft Entra ID.
2. O Microsoft Entra ID emite um JWT para a audience da API.
3. O backend consumidor chama o microservico com `Authorization: Bearer <jwt>`.
4. O microservico valida assinatura, issuer, audience, tenant, `exp` e `nbf`.
5. O microservico identifica o consumidor por `appid` ou `azp`.
6. O consumidor interno e resolvido por `entra_app_id`, primeiro em banco e depois no bootstrap config se ainda nao houver registro persistido.
7. A API aplica scopes e autorizacao por recurso com `ConsumerAuthorizationService`.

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

Login Entra humano nao cria `admin_user` duplicado para cada Outlook. A conta precisa existir em `calendar_accounts.owner_email`, estar com `panel_access_enabled=true`, `panel_access_status=active` e possuir perfil de calendario. `calendar_accounts` sao os usuarios/contas Outlook reais; `admin_users` ficam para bootstrap/local. Roles tecnicas como `platform_admin` nao sao perfis de calendario; o perfil global de calendario e `calendar_global_access`.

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

```text
ENTRA_TENANT_ID=00000000-0000-0000-0000-000000000000
ENTRA_EXPECTED_AUDIENCE=api://calendar-global-api
ENTRA_JWKS_CACHE_SECONDS=3600
```

Consumers, scopes, operations e grants ficam em banco e sao a fonte preferencial em runtime. `INTERNAL_AUTH_CONSUMERS_JSON` continua existindo como bootstrap inicial/fallback emergencial para cadastrar ou reparar consumers com comandos CLI. O JWT nao e fonte de permissao de dominio.

Exemplo:

```json
{
  "home_office": {
    "consumer_id": "home_office",
    "entra_app_id": "APP_ID_DO_HOME_OFFICE",
    "source_system": "home_office",
    "enabled": true,
    "scopes": ["events.read", "events.write", "sync.read"],
    "allow_all_accounts": true,
    "allowed_event_sources": ["home_office"],
    "allowed_operations": ["events.create", "events.read", "events.update", "events.delete", "sync.read"],
    "capabilities": {"organization_override": true},
    "allowed_ips": [],
    "allowed_cidrs": []
  },
  "calendar_global": {
    "consumer_id": "calendar_global",
    "entra_app_id": "APP_ID_DO_CALENDAR_GLOBAL",
    "source_system": "calendar_global",
    "enabled": true,
    "scopes": [
      "events.read",
      "events.write",
      "events.respond",
      "events.cancel",
      "events.forward",
      "sync.read",
      "sync.admin"
    ],
    "allow_all_accounts": true,
    "allowed_event_sources": ["calendar_global", "microsoft_graph"],
    "allowed_operations": [
      "events.create",
      "events.read",
      "events.update",
      "events.delete",
      "events.respond",
      "events.cancel",
      "events.forward",
      "sync.read",
      "sync.full",
      "sync.incremental",
      "sync.range",
      "sync.recover",
      "sync.job.reprocess",
      "sync.account.archive",
      "telemetry.read"
    ],
    "capabilities": {"organization_override": true},
    "allowed_ips": [],
    "allowed_cidrs": []
  }
}
```

## Governanca Persistida de Consumers

O cadastro runtime fica nas tabelas:

- `api_consumers`: identidade logica, `entra_app_id`, `source_system`, status e `allow_all_accounts`;
- `api_consumer_scopes`: scopes aceitos por middleware de rota;
- `api_consumer_operations`: operacoes de dominio aceitas pelo `ConsumerAuthorizationService`;
- `api_consumer_grants`: grants por `owner_email`, `team_code`, `sector_code` e `event_source`.

O resolver de autenticacao consulta primeiro `api_consumers.entra_app_id`. Se encontrar, usa exclusivamente os scopes, operations e grants persistidos. O JSON de config so e usado quando nao existe consumer persistido para aquele App Registration.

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

`--apply` e idempotente e grava auditoria em `audit_logs` para criacao/atualizacao de consumers e grants. Segredos do Entra ID nao sao armazenados no banco; somente `entra_app_id` e politicas internas.

Primeira carga recomendada:

1. Configure `ENTRA_TENANT_ID`, `ENTRA_EXPECTED_AUDIENCE` e os `entra_app_id` reais no `INTERNAL_AUTH_CONSUMERS_JSON`.
2. Execute `php artisan migrate --force`.
3. Execute `php artisan consumers:sync-from-config --dry-run` e confirme `consumers_read > 0`.
4. Execute `php artisan consumers:sync-from-config --apply`.
5. Execute `php artisan consumers:list` e `php artisan consumers:show calendar_global`.

Se o comando informar campo ausente, ajuste o bloco indicado. O formato minimo esperado e:

```json
{"consumer_id":"calendar_global","entra_app_id":"00000000-0000-0000-0000-000000000000","source_system":"calendar_global","enabled":true,"scopes":["events.read"],"allow_all_accounts":false,"allowed_owner_emails":[],"allowed_team_codes":[],"allowed_sector_codes":[],"allowed_event_sources":["calendar_global"],"allowed_operations":["events.read"]}
```

## Registro da Resource API no Entra ID

1. Crie ou use o App Registration que representa a API Calendar Global.
2. Em **Expose an API**, defina o Application ID URI:

```text
api://calendar-global-api
```

3. Use esse valor em `ENTRA_EXPECTED_AUDIENCE`.
4. Garanta que o tenant usado no token seja o mesmo `ENTRA_TENANT_ID`.

## Registro dos Consumidores

Para cada sistema consumidor, crie um App Registration proprio:

- Home Office
- Portal RH
- Calendar Global Admin
- futuros sistemas integradores

Para cada App Registration consumidor:

1. Anote o **Application (client) ID**.
2. Crie um client secret.
3. Conceda permissao para a API exposta.
4. Use o client ID em `entra_app_id` no consumer interno correspondente.

## Obter Token via Client Credentials

Request:

```http
POST https://login.microsoftonline.com/{tenant}/oauth2/v2.0/token
Content-Type: application/x-www-form-urlencoded
```

Body:

```text
client_id=APP_ID_DO_CONSUMIDOR
client_secret=CLIENT_SECRET_DO_CONSUMIDOR
grant_type=client_credentials
scope=api://calendar-global-api/.default
```

Exemplo `curl`:

```bash
curl -X POST "https://login.microsoftonline.com/{tenant}/oauth2/v2.0/token" \
  -H "Content-Type: application/x-www-form-urlencoded" \
  -d "client_id=APP_ID_DO_CONSUMIDOR" \
  -d "client_secret=CLIENT_SECRET_DO_CONSUMIDOR" \
  -d "grant_type=client_credentials" \
  -d "scope=api://calendar-global-api/.default"
```

## Chamar a API

```bash
curl -X GET "http://localhost:48080/api/events" \
  -H "Authorization: Bearer ACCESS_TOKEN_JWT" \
  -H "X-Source-System: calendar_global" \
  -H "Accept: application/json"
```

Para escrita:

```bash
curl -X POST "http://localhost:48080/api/events" \
  -H "Authorization: Bearer ACCESS_TOKEN_JWT" \
  -H "X-Source-System: calendar_global" \
  -H "Content-Type: application/json" \
  -d '{"owner_email":"owner@example.com","event_type":"personal_event","title":"Reuniao","starts_at":"2026-04-08T10:00:00-03:00","ends_at":"2026-04-08T11:00:00-03:00","timezone":"America/Sao_Paulo","is_all_day":false,"external_reference":"ref-1","idempotency_key":"idem-1"}'
```

## Autorizacao por Recurso

Autenticacao e autorizacao sao camadas separadas:

- o JWT prova quem chamou;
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
| `/api/events` | `POST` | `events.write` | `calendar_global`, `home_office` |
| `/api/events/{eventId}` | `PATCH` | `events.write` | `calendar_global`, `home_office` |
| `/api/events/{eventId}` | `DELETE` | `events.write` | `calendar_global`, `home_office` |
| `/api/events` | `GET` | `events.read` | `calendar_global`, `home_office` |
| `/api/events/{eventId}` | `GET` | `events.read` | `calendar_global`, `home_office` |
| `/api/events/{eventId}/telemetry` | `GET` | `sync.read` | `calendar_global` |
| `/api/events/{eventId}/respond` | `POST` | `events.respond` | `calendar_global` |
| `/api/events/{eventId}/cancel` | `POST` | `events.cancel` | `calendar_global` |
| `/api/events/{eventId}/forward` | `POST` | `events.forward` | `calendar_global` |
| `/api/calendar-view` | `GET` | `events.read` | `calendar_global`, `home_office` |
| `/api/sync-status` | `GET` | `sync.read` | `calendar_global`, `home_office` |
| `/api/sync/accounts/{id}/range` | `POST` | `sync.admin` | `calendar_global` |

## Erros de Autenticacao

- `401 INTERNAL_AUTHENTICATION_REQUIRED`: header `Authorization` ausente.
- `401 INTERNAL_AUTHENTICATION_MALFORMED`: header `Authorization` malformado.
- `401 ENTRA_JWT_MALFORMED`: JWT malformado.
- `401 ENTRA_JWT_INVALID_SIGNATURE`: assinatura invalida ou chave `kid` nao encontrada.
- `401 ENTRA_JWT_INVALID_AUDIENCE`: `aud` diferente de `ENTRA_EXPECTED_AUDIENCE`.
- `401 ENTRA_JWT_INVALID_ISSUER`: `iss` diferente do tenant configurado.
- `401 ENTRA_JWT_INVALID_TENANT`: `tid` diferente de `ENTRA_TENANT_ID`.
- `401 ENTRA_JWT_EXPIRED`: token expirado.
- `401 ENTRA_JWT_NOT_YET_VALID`: token ainda nao valido.
- `401 ENTRA_JWT_MISSING_APPID`: token sem `appid` e sem `azp`.
- `401 ENTRA_JWT_CONSUMER_NOT_MAPPED`: `appid`/`azp` nao mapeado para consumer interno.
- `401 ENTRA_JWT_CONSUMER_DISABLED`: consumer mapeado desabilitado.

## Teste Local no Docker

1. Configure `ENTRA_TENANT_ID`, `ENTRA_EXPECTED_AUDIENCE` e `INTERNAL_AUTH_CONSUMERS_JSON` inicial.
2. Rode `php artisan migrate --force`.
3. Rode `php artisan consumers:sync-from-config --dry-run` e depois `--apply`.
4. Solicite token no Entra com `client_credentials`.
5. Chame a API local:

```powershell
curl.exe -X GET "http://localhost:48080/api/events" `
  -H "Authorization: Bearer $env:ACCESS_TOKEN" `
  -H "X-Source-System: calendar_global" `
  -H "Accept: application/json"
```

## Impacto no Home Office

O Home Office deve deixar de enviar bearer token fixo e assinatura estatica. O backend do Home Office deve:

1. manter `client_id` e `client_secret` do seu App Registration em ambiente seguro;
2. pedir token ao Entra com `scope=api://calendar-global-api/.default`;
3. cachear o token ate proximo do vencimento;
4. enviar `Authorization: Bearer <jwt>` ao microservico;
5. continuar enviando apenas payloads que pertencam ao seu escopo funcional.

Nunca exponha `client_secret` ou token server-to-server no frontend.
