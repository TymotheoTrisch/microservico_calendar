# Funcionalidades Tecnicas

Documento central das funcionalidades tecnicas do microservico. Consolida autenticacao operacional, token, sincronizacao, telemetria, observabilidade, diagnostico de publicacao, reconciliacao, boas praticas e troubleshooting tecnico.


## Autenticacao e tokens

## Modelo atual

As rotas operacionais nao dependem de Microsoft Entra ID M2M (`client_credentials`).

O microservico emite seu proprio token opaco para integracoes confiaveis. O fluxo principal para HR System e External Partner e:

1. A integracao usa credencial local do microservico (`credential_id + client_secret`).
2. A integracao chama `POST /api/auth/token`.
3. O microservico valida a credencial local, que tem secret salvo apenas como hash.
4. Para acoes humanas, o microservico valida tambem o token Microsoft/Entra do usuario em `user_assertion`.
5. O microservico emite token opaco em `auth_sessions`.
6. A integracao chama as rotas operacionais com `Authorization: Bearer <token_do_microservico>`.
7. O backend valida token, source system, scopes, operations e grants.

`X-Source-System` continua sendo contexto contratual, mas nao e identidade.

Permissoes de lideres/operadores nao devem ser diferentes por natureza entre HR System e External Partner. Ambas as aplicacoes podem receber grants equivalentes para `POST`, update e delete em calendarios de terceiros. A autorizacao vem do microservico, nao do nome da aplicacao.

O fluxo de integracao de terceiros esta detalhado em
`docs/FUNCTIONALITIES.md`. Melhorias futuras ficam somente em
este documento consolidado e os pull requests.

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
php artisan auth:service-credentials:create external_partner --json
php artisan auth:service-credentials:list
php artisan auth:service-credentials:revoke <credential_id> --reason=rotation
php artisan auth:sessions:list
```

O secret gerado aparece apenas na criacao. `list` exibe somente `secret_hint`.

## `POST /api/auth/token`

Rota alvo para emitir token operacional do microservico.

Grants:

- `trusted_application`: funcional No modelo atual; valida somente a aplicacao confiavel por credencial local.
- `trusted_application_user`: funcional; valida aplicacao confiavel e identidade Microsoft/Entra do lider/operador.

O endpoint tecnico de login e `POST /api/auth/token` com `grant_type=trusted_application`.

Request:

```json
{
  "grant_type": "trusted_application",
  "credential_id": "hr_system-xxxxxxxxxxxxxxxx",
  "client_secret": "__SECRET_EXIBIDO_APENAS_NA_CRIACAO__",
  "source_system": "hr_system"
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
      "consumer_id": "hr_system",
      "display_name": "HR System",
      "source_system": "hr_system"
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
  "credential_id": "hr_system-xxxxxxxxxxxxxxxx",
  "client_secret": "__SECRET_DA_INTEGRACAO__",
  "source_system": "hr_system",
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
      "consumer_id": "hr_system",
      "display_name": "HR System",
      "source_system": "hr_system"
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

O bootstrap por email/senha continua como primeira carga/emergencia quando `ADMIN_BOOTSTRAP_ENABLED=true`; ele tambem cria sessao persistida e revogavel. A renovacao usa `POST /api/admin/auth/refresh`: o frontend tenta renovar antes da expiracao e limpa a sessao se a renovacao falhar. Para sessoes Entra de Conta Outlook, refresh tambem revalida a conta e o perfil atuais; se o acesso foi desabilitado ou o perfil retirado, a sessao nao e renovada.

Se `admin_users.must_change_password=true`, o backend permite apenas `GET /api/admin/auth/me`, `POST /api/admin/auth/change-password`, `POST /api/admin/auth/logout` e refresh. As demais rotas admin retornam `403` com codigo `PASSWORD_CHANGE_REQUIRED`. A troca de senha exige senha atual correta, senha nova forte, confirmacao, impede reutilizar a senha atual, limpa a flag e revoga outras sessoes do mesmo usuario.

`X-Source-System` pode continuar sendo enviado como contexto contratual, mas nao e identidade. A identidade vem somente do JWT validado.

`X-Request-Signature`, bearer token fixo, `access_tokens` e `signing_secrets` sao anteriors e nao fazem parte do pipeline funcional de autenticacao.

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
docker compose exec -T app php artisan consumers:show external_partner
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
  "allowed_event_sources": ["external_partner"],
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

## Impacto no HR System e External Partner

HR System e External Partner usam credenciais locais no backend para obter token opaco em POST /api/auth/token. Para operacoes humanas, usam `trusted_application_user`; `source_system` permanece contexto/auditoria e nao define permissao.


## Sincronizacao

## Timezone operacional

Timestamps operacionais de sincronizacao sao persistidos como `timestamp with time zone` e tratados como instantes UTC. Respostas de API para jobs, checkpoints, status de conta, recover e health devem serializar esses campos em ISO8601 UTC com sufixo `Z`.

Essa regra nao altera a semantica funcional dos eventos de calendario. `calendar_events.starts_at`, `calendar_events.ends_at`, `calendar_events.timezone`, recorrencia e payload Microsoft Graph continuam preservando o timezone e a interpretacao do evento.

O frontend administrativo converte timestamps operacionais para `VITE_ADMIN_DISPLAY_TIMEZONE`, com padrao `America/Sao_Paulo`.

Em ambientes PostgreSQL, configure `DB_TIMEZONE=America/Sao_Paulo` quando `APP_TIMEZONE` tambem estiver em `America/Sao_Paulo`. Isso evita gravar timestamps operacionais como wall-clock local interpretado como UTC pelo banco. O comando `ops:normalize-operational-timezones` e um reparo one-shot para bases que ja foram gravadas dessa forma; ele exclui tabelas de eventos e, apos aplicado, registra marcador em `audit_logs` para bloquear repeticao acidental.

## Resposta objetiva

O sync incremental do sistema atual e hibrido:

- automatico para a recorrencia normal
- manual por API para operacao administrativa

## Diagnostico real da implementacao

### Quem dispara o incremental recorrente

O proprio microservico, via scheduler interno do Laravel.

### Onde isso esta definido

- comando e agendamento: [routes/console.php](/routes/console.php)
- cron configuravel: [config/services.php](/config/services.php)
- processo operacional do scheduler: [docker-compose.yml](/docker-compose.yml)

### Frequencia atual

O cron vem de `services.sync.incremental_schedule_cron` e o default do projeto e:

```text
*/5 * * * *
```

Ou seja, a cada 5 minutos por padrao.

### Como o fluxo automatico acontece

1. O scheduler executa `sync:incremental-all`.
2. O comando chama `SyncAdministrationService::requestIncrementalSyncForAll('external_partner')`.
3. O servico percorre contas com `sync_enabled=true`.
4. Para cada conta, cria ou reutiliza job incremental.
5. O job vai para a fila `sync`.
6. O worker executa `CalendarAccountGraphSyncExecutionService`.
7. O servico consulta o Graph, aplica a politica de autoridade e atualiza checkpoint e read model.

### Onde existe disparo manual

Rotas administrativas:

- `DELETE /api/sync/accounts/{calendarAccountId}`
- `POST /api/sync/accounts/{calendarAccountId}/full`
- `POST /api/sync/accounts/{calendarAccountId}/incremental`
- `POST /api/sync/accounts/{calendarAccountId}/range`
- `POST /api/sync/accounts/{calendarAccountId}/recover`
- `POST /api/sync/jobs/{syncJobId}/reprocess`

Essas rotas sao operacionais, usam token local emitido por `/api/auth/token` e aceitam qualquer consumer ativo cadastrado com escopo `sync.admin`, operacao `sync.*` correspondente e grant sobre a `calendar_account` alvo. Em `trusted_application_user`, o ator tambem precisa ter escrita sobre a conta. JWT Entra M2M de consumidor nao e aceito nas rotas operacionais.

### Cadastro de Conta Outlook

Contas Outlook novas devem ser cadastradas explicitamente antes de qualquer sync ou escrita de eventos. Use:

- `POST /api/calendar-accounts`

Body:

```json
{
  "owner_email": "diego.machado@secullum.com.br",
  "sync_enabled": true,
  "panel_access_enabled": true,
  "calendar_access_profile": "global_read_write",
  "panel_access_notes": "observacao opcional"
}
```

A rota valida a conta na Microsoft/organizacao, persiste o cadastro e enfileira um sync full inicial. Se a conta ja existir, retorna `409 CALENDAR_ACCOUNT_ALREADY_EXISTS`.

Use `calendar_access_profile` com o codigo vigente do perfil. Os codigos padrao atuais sao:

| `calendar_access_profile` | Significado |
| --- | --- |
| `own_read_only` | propria conta: somente leitura |
| `own_read_write` | propria conta: leitura e escrita |
| `own_write_team_sector_read` | propria escrita + equipe/setor leitura |
| `own_write_team_sector_write` | propria/equipe/setor: leitura e escrita |
| `own_write_team_read` | propria escrita + equipe leitura |
| `global_read_write` | todos os calendarios: leitura e escrita |

Esses codigos podem ser alterados na tela de Perfis de calendario. Integracoes externas devem enviar o codigo vigente retornado pela Admin API, nao um valor fixo antigo.

Esses codigos podem ser alterados na tela de Perfis de calendario. Integracoes externas devem buscar/usar o codigo vigente retornado pela Admin API, nao um valor fixo antigo.

Para alterar um cadastro ja existente pela integracao externa, use:

- `PATCH /api/calendar-accounts/{id}`

Body:

```json
{
  "sync_enabled": true,
  "panel_access_enabled": true,
  "calendar_access_profile": "global_read_write",
  "panel_access_notes": "observacao opcional"
}
```

Nao use `PATCH /api/admin/calendar-accounts/{id}` fora do painel administrativo. A rota `/api/admin/*` segue contrato e autorizacao do painel; a rota `/api/calendar-accounts/{id}` segue contrato operacional para sistemas externos.

### Sync manual

As rotas de sync nao criam cadastro e nao alteram governanca/perfil da Conta Outlook:

- `POST /api/sync/accounts/{calendarAccountId}/full`
- `POST /api/sync/accounts/{calendarAccountId}/incremental`
- `POST /api/sync/accounts/{calendarAccountId}/range`

`{calendarAccountId}` pode ser UUID interno ou `owner_email` URL-encoded de uma conta ja cadastrada. Se a conta nao existir, retorna `404 CALENDAR_ACCOUNT_NOT_REGISTERED`.

Exemplo:

```http
POST /api/sync/accounts/diego.machado%40secullum.com.br/full
X-Source-System: external_partner
Authorization: Bearer <token-opaco-local>
```

Erros comuns:

- `404 CALENDAR_ACCOUNT_NOT_REGISTERED`: conta nao cadastrada no microservico.
- `403 FORBIDDEN`: o token/ator nao tem permissao para executar `sync.full`, `sync.incremental` ou `sync.range` sobre a conta alvo.

Para `trusted_application_user`, `sync.full` e os demais syncs administrativos sao tratados como operacao de escrita. O usuario representado pelo token precisa ter acesso de escrita sobre a conta alvo:

- propria conta, se o perfil permite escrita propria;
- mesma equipe, se o perfil permite escrita de equipe e ambas as contas possuem o mesmo `team_code`;
- mesmo setor, se o perfil permite escrita de setor e ambas as contas possuem o mesmo `sector_code`;
- todos os calendarios, somente se o perfil permite escrita global.

Se a conta alvo estiver sem `team_code` e `sector_code`, um usuario diferente dela nao tera acesso por equipe/setor; nesse caso a chamada retorna `403 FORBIDDEN`.

## Conclusao objetiva

- modo atual: hibrido
- mecanismo principal: scheduler interno + fila Redis
- frequencia padrao: 5 minutos
- dependencia de chamada externa para recorrencia normal: nao
- dependencia operacional de infraestrutura local: sim, `scheduler`, `worker` e `redis`

## Full sync x incremental sync

### Full sync

Objetivo:

- carga inicial ou recarga completa da conta

Caracteristicas:

- quando nao ha checkpoint, considera janela inicial configurada por `SYNC_INITIAL_LOOKBACK_DAYS` e `SYNC_INITIAL_LOOKAHEAD_DAYS`
- ignora o checkpoint atual e reconstrui o estado da conta dentro da janela de sync

Quando usar:

- onboarding de agenda
- recuperacao apos desvio local
- correcao operacional controlada

### Incremental sync

Objetivo:

- manutencao recorrente do dia a dia

Caracteristicas:

- reutiliza `checkpoint_token` quando existir
- busca apenas mudancas delta desde o ultimo ponto conhecido
- quando nao ha checkpoint, tambem usa a janela inicial configurada por `SYNC_INITIAL_LOOKBACK_DAYS` e `SYNC_INITIAL_LOOKAHEAD_DAYS`
- se o Microsoft Graph retornar `410 Gone` com `SyncStateNotFound` ou token delta invalido, o erro e classificado como `GRAPH_DELTA_TOKEN_EXPIRED`; o checkpoint local e invalidado, a conta fica `requires_resync=true`/`checkpoint_status=expired` e o proximo incremental da conta e convertido em full sync seguro
- e o modo padrao da rotina automatica

Quando usar:

- operacao normal
- manutencao de contas ja onboarding

## Checkpoints

O progresso por conta fica em `sync_checkpoints`.

Uso pratico:

- evitar full sync desnecessario
- reduzir trafego com o Graph
- permitir retomada incremental

### Range sync explicito

Objetivo:

- sincronizar um intervalo solicitado pelo cliente antes de abrir uma grade de calendario
- manter `GET /api/calendar-view` rapido e sem efeito colateral
- reparar eventos incompletos dentro do range usando a hidratacao seletiva por GET quando necessario

Endpoint:

```http
POST /api/sync/accounts/{calendarAccountId}/range
```

Corpo:

```json
{
  "starts_at": "2026-04-01T00:00:00-03:00",
  "ends_at": "2026-04-30T23:59:59-03:00"
}
```

Esse job usa `calendarView` do Microsoft Graph para o intervalo informado, atualiza `calendar_events` e `calendar_event_read_models`, preserva `event_links.provider_event_id` e nao avanca o checkpoint delta da conta. O consumidor deve chamar o range sync de forma explicita e depois consultar `GET /api/calendar-view` para ler o estado local.

Campos de interesse:

- `provider`
- `checkpoint_key`
- `checkpoint_token`
- `synced_at`

Durante uma rodada paginada, o servico salva checkpoint parcial com o `nextLink` apos cada pagina processada. Se o Graph ou o limitador interno falhar depois disso, a proxima tentativa pode continuar do ponto salvo em vez de recomecar desde a primeira pagina.

Checkpoint expirado nao deve ser reprocessado com o mesmo delta token. A recuperacao operacional correta e full sync controlado para gerar novo deltaLink, sem apagar `event_links` validos nem recriar eventos publicados.

## Janela inicial de delta

Para contas sem `checkpoint_token`, o sync nao deve tentar carregar historico ilimitado. A janela padrao e:

```text
SYNC_INITIAL_LOOKBACK_DAYS=30
SYNC_INITIAL_LOOKAHEAD_DAYS=30
```

Isso significa 30 dias para tras e 30 dias para frente na primeira carga delta/full da conta. Depois que um `deltaLink` e salvo, os syncs seguintes usam o checkpoint do Microsoft Graph.

`SYNC_FULL_LOOKBACK_DAYS` fica reservado para compatibilidade/configuracao historica, mas o fluxo delta por conta usa a janela inicial separada acima.

## Read model e sync

O sync nao atualiza apenas `calendar_events`. Ele tambem projeta o estado em `calendar_event_read_models`, que e a base das consultas de tela.

Consequencia pratica:

- a tela do Calendario Global nao precisa chamar Graph
- a tela depende do sucesso do sync e do estado do read model

## Diagnostico por evento

As respostas de evento incluem `publication_diagnostics`, uma telemetria local consolidada para entender o estado Graph sem consultar o Microsoft Graph em leitura.

Runbook detalhado:

- [publication-diagnostics.md](publication-diagnostics.md)

Origem dos dados:

- `event_links`: tem precedencia e define `linked`, `updated` ou `deleted`
- `sync_jobs`: usado quando nao ha link, via `payload.event_id` ou `payload.calendar_event_id`
- `integration_errors`: complementa erro e `retryable`

Estados:

- `linked` ou `updated`: existe link ativo com `event_links.provider_event_id`
- `deleted`: o link Graph foi marcado como deletado
- `pending` ou `processing`: ultimo job ainda nao terminou
- `failed`: ultimo job falhou sem erro retryable
- `retrying`: ultimo job falhou com erro retryable
- `inconsistent`: ha job `completed`, mas nao existe `event_link`
- `not_applicable`: nao ha telemetria Graph aplicavel; para External Partner sem link nem job, vem com flag `orphan`

Esse bloco e exposto em `GET /api/events/{id}`, `GET /api/events` e `GET /api/calendar-view`. Ele nao expoe payload bruto do Graph, tokens, assinaturas ou stack trace; mensagens de erro sao sanitizadas.

## Mecanismos de protecao ja existentes

### `withoutOverlapping()` no scheduler

Evita disparo concorrente da rotina recorrente.

### Dedupe de job ativo

`SyncAdministrationService` reutiliza job ativo do mesmo tipo para a mesma conta quando aplicavel.

### Lock por conta e modo

`CalendarAccountGraphSyncExecutionService` usa `Cache::lock()` para impedir execucoes simultaneas do mesmo modo para a mesma conta.

### Rate limit interno do Graph

Cada chamada ao Microsoft Graph passa por `GraphRateLimitGuard`. O limite padrao e:

```text
MICROSOFT_GRAPH_RATE_LIMIT_PER_MINUTE=60
```

O bucket e por minuto, por `source_system` e por identificador da conta Graph (`provider_account_id` ou `owner_email`). Portanto, nao e global do tenant inteiro: uma conta com carga inicial grande pode atingir o limite dela sem bloquear outras contas.

Quando `GRAPH_RATE_LIMITED` aparecer com a mensagem `Internal Graph rate limit reached for the current minute window.`, o bloqueio veio do microservico antes da chamada real ao Graph. A recuperacao operacional pode ser feita por:

```http
POST /api/sync/accounts/{calendarAccountId}/recover
```

Recover limpa estado operacional local, rate limit e jobs ativos stale. Ele nao chama Microsoft Graph, nao recria eventos, nao apaga vinculos validos e nao substitui full sync quando o delta token expirou.

Depois solicite novamente `/incremental` ou `/full`.

## Otimizacao de hidratacao do delta

O client Graph solicita `$select` no delta com os campos usados pelo dominio (`subject`, `body`, `start`, `end`, `attendees`, `organizer`, `location`, `locations`, `onlineMeeting`, `recurrence`, `webLink`, `changeKey`, entre outros).

O GET adicional por ID agora e excecao:

- nao ocorre para item deletado;
- nao ocorre quando o delta ja contem os campos criticos esperados;
- ocorre quando o delta ativo vem incompleto, por exemplo sem `subject`, `start`, `end`, `organizer`, `webLink` ou `changeKey`.

O checkpoint e a auditoria registram `pages_processed`, `delta_items_seen`, `hydration_gets` e se a janela inicial foi aplicada.

## Reidratar eventos incompletos ja importados

Se eventos ja salvos aparecem como `External event` ou sem campos principais, rode primeiro em modo seguro:

```bash
php artisan graph:rehydrate-incomplete-events --owner-email=filipe.baldi@secullum.com.br --from=2026-04-28 --to=2026-04-29 --dry-run
```

Se o relatorio mostrar candidatos reparaveis, aplique:

```bash
php artisan graph:rehydrate-incomplete-events --owner-email=filipe.baldi@secullum.com.br --from=2026-04-28 --to=2026-04-29 --apply
```

O comando busca o evento completo por `event_links.provider_event_id`, preserva `event_links`, preserva `external_reference` e reprojeta `calendar_event_read_models`. Se o Graph tambem nao devolver assunto, o evento permanece como `External event` e o metadata registra `graph_payload_limited`.

Quando um evento ja esta completo, mas ha suspeita de divergencia de horario ou
outro campo em relacao ao Outlook, use `--include-complete`. Esse modo consulta
tambem eventos completos vinculados ao Graph e aplica somente diferencas
confirmadas pelo provider:

```bash
php artisan graph:rehydrate-incomplete-events --owner-email=filipe.baldi@secullum.com.br --from=2026-07-08 --to=2026-07-09 --dry-run --include-complete
php artisan graph:rehydrate-incomplete-events --owner-email=filipe.baldi@secullum.com.br --from=2026-07-08 --to=2026-07-09 --apply --include-complete
```

Prefira intervalos pequenos ao usar `--include-complete`, pois cada evento
vinculado exige uma leitura no Graph e participa do rate limit por conta.

## Sincronizar grupos organizacionais do Entra ID

O snapshot organizacional de `calendar_accounts` e resolvido dinamicamente pelo Microsoft Graph a partir dos grupos do proprio usuario. O microservico nao depende mais de IDs fixos de equipe/setor no `.env` e nao precisa de comando manual para a rotina normal.

Quando a resolucao acontece automaticamente:

- cadastro explicito de `calendar_account`, quando nao ha `organization` confiavel no payload;
- sync full;
- sync incremental;
- sync range.

As leituras continuam locais:

- `GET /api/events`
- `GET /api/events/{id}`
- `GET /api/calendar-view`
- `GET /api/sync-status`

Essas rotas nao fazem lookup online no Graph. Elas leem `team_code`, `team_name`, `sector_code`, `sector_name`, `organization_resolution_status` e `organization_resolution_source` ja persistidos em `calendar_accounts`, `calendar_events` e `calendar_event_read_models`.

### Configuracao dinamica

Configure regras de classificacao por prefixo:

```text
ENTRA_ORG_AUTO_RESOLUTION_ENABLED=true
ENTRA_ORG_RESOLUTION_CACHE_SECONDS=3600
ENTRA_ORG_TEAM_GROUP_PREFIXES="Equipe "
ENTRA_ORG_SECTOR_GROUP_PREFIXES="Setor "
```

Ou, quando precisar de regras mais explicitas, use JSON:

```text
ENTRA_ORG_GROUP_CLASSIFICATION_RULES='[{"type":"team","name_prefix":"Equipe "},{"type":"sector","name_prefix":"Setor "}]'
```

Cada regra pode classificar por `name_prefix` ou `name_regex`. O `type` aceito e `team` ou `sector`.
Depois das regras explicitas, se nenhum setor foi classificado, o microservico pode inferir setor quando o Graph retornar exatamente um grupo ainda nao classificado com `securityEnabled=true` e `mail` valido. Esse fallback usa somente atributos retornados pelo Graph, sem IDs ou nomes fixos no `.env` ou no codigo. Se houver mais de um candidato, a conta fica em conflito `pending/unresolved`.

### Fonte Graph usada

Para cada conta envolvida, o microservico consulta os grupos do usuario:

```http
GET /users/{userId}/transitiveMemberOf/microsoft.graph.group?$select=id,displayName,mail,securityEnabled
```

O `userId` usado e `provider_account_id` quando existir; caso contrario, `owner_email`.

### Mapeamento persistido

Para cada grupo classificado:

- `team_code` recebe o `id` do grupo Entra ID de equipe;
- `team_name` recebe o `displayName` do grupo Entra ID de equipe;
- `sector_code` recebe o `id` do grupo Entra ID de setor;
- `sector_name` recebe o `displayName` do grupo Entra ID de setor.

`team_code` e `sector_code` continuam sendo IDs estaveis dos grupos Entra ID, normalizados para lowercase na escrita. Filtros da API tambem normalizam a entrada para preservar consulta case-insensitive sem `LOWER(...)` no SQL.

### Conflitos, pendencias e falhas

Se o usuario estiver em mais de uma equipe classificada, o snapshot fica `pending/unresolved` com conflito registrado nos metadados. O mesmo vale para multiplos setores classificados ou multiplos candidatos inferidos por `securityEnabled=true` e `mail` valido. O microservico nao escolhe automaticamente entre grupos concorrentes.

A listagem administrativa de Contas Outlook retorna `organization_diagnostics` com a causa legivel da falta de vinculo e os grupos candidatos (`id` e `name`). A tela exibe esse diagnostico para orientar o ajuste pelo TI sem consultar o Graph durante a leitura.

Se nenhum grupo classificado for encontrado, o snapshot fica `pending/unresolved`.

Se a chamada ao Graph falhar, o snapshot existente da conta nao e limpo automaticamente. A falha e registrada em auditoria/log operacional e o sync de calendario continua, para evitar que um problema de resolucao organizacional bloqueie a importacao de eventos.

### Comando manual de reparo

O comando continua existindo como ferramenta de backfill/reparo operacional, mas agora usa a mesma logica dinamica por usuario:

```bash
php artisan graph:sync-organization-groups
```

Ele varre contas `source_system=external_partner`, consulta os grupos de cada usuario, aplica as regras de classificacao e propaga o snapshot para eventos e read model.

Validacao no Docker:

```bash
docker compose exec app php artisan graph:sync-organization-groups
```

Variaveis legadas como `ENTRA_GROUP_TEAM_A_ID`, `ENTRA_GROUP_TEAM_B_ID`, `ENTRA_GROUP_TEAM_C_ID`, `ENTRA_GROUP_TEAM_D_ID` e `ENTRA_GROUP_SUPPORT_SECTOR_ID` nao sao mais usadas pelo fluxo atual.

### Permissoes Graph

Como o microservico usa client credentials, as permissoes precisam ser **Application permissions** com admin consent. Para a resolucao organizacional dinamica, o app precisa conseguir ler grupos do usuario por `transitiveMemberOf`; veja o detalhamento em [Seguranca](SECURITY.md#permissoes-microsoft-graph).

## Riscos do modelo atual

- se o processo `scheduler` parar, o incremental recorrente deixa de rodar
- se o `worker` parar, jobs acumulam na fila `sync`
- se Redis falhar, fila e locks sao impactados
- consumidores podem interpretar errado e achar que precisam chamar `/api/sync/...` para a base continuar viva

## Recomendacao arquitetural

O modelo ideal para producao, dado o codigo atual, e manter o desenho hibrido:

- scheduler interno como mecanismo oficial da rotina recorrente
- endpoints administrativos para bootstrap, suporte e recuperacao

Justificativa:

- preserva autonomia do microservico
- evita acoplamento com um sistema externo apenas para disparar API periodicamente
- mantem controle operacional explicito para casos especiais

## Ajuste minimo recomendado

Nao e necessario reescrever o mecanismo.

O ajuste correto e operacional e documental:

- tratar `scheduler` como componente obrigatorio de producao
- tratar `worker` como componente obrigatorio de producao
- monitorar atraso da fila `sync`
- monitorar idade do ultimo job concluido
- monitorar `last_synced_at` por conta em `GET /api/sync-status`

## Quando usar sync manual

Use os endpoints administrativos quando:

- uma conta acabou de ser onboarded
- uma conta precisa de recarga completa
- um job falhou e a causa ja foi corrigida
- um operador precisa forcar atualizacao pontual
- uma conta precisa sair da rotina de sync porque o colaborador foi desligado ou a conta era apenas de teste

Nao use sync manual como mecanismo padrao de tela, login ou leitura.

## Quando nao usar sync manual

Nao dispare sync por usuario toda vez que alguem abrir o sistema global.

Esse desenho:

- aumenta trafego
- pressiona fila e provider
- nao melhora leitura consolidada
- rompe a intencao do read model local

## Como validar em ambiente local

### Comando agendado

O scheduler do compose roda:

```text
php artisan schedule:work
```

### Worker de fila

O worker do compose roda:

```text
php artisan queue:work redis --queue=sync,default --sleep=1 --tries=5 --backoff=5
```

### Observacao sobre validacao fora do container

Em shells sem extensao `phpredis`, alguns comandos de introspecao do Laravel podem falhar. Nesses casos, valide:

- `routes/console.php`
- `config/services.php`
- `docker-compose.yml`
- `GET /api/sync-status`

## Runbook rapido

### Conta nova sem eventos

1. chamar `POST /api/calendar-accounts`
2. acompanhar o `full sync` inicial criado pelo cadastro
3. acompanhar `sync-status`
4. depois consultar `calendar-view`

### Conta desatualizada

1. confirmar `last_synced_at`
2. verificar backlog da fila `sync`
3. acionar incremental manual se necessario

### Job falho

1. identificar erro em `sync-status`
2. corrigir causa
3. chamar `reprocess`



docker compose exec app php artisan sync:incremental-all


## Observabilidade

## Objetivo

A observabilidade deste servico existe para responder rapidamente:

- quem chamou
- o que foi feito
- em qual entidade
- com qual resultado
- se houve falha local ou externa

## Logs

O servico usa logs estruturados em JSON.

Campos de contexto esperados:

- `request_id`
- `correlation_id`
- `source_system`
- `operation_type`
- `entity_type`
- `entity_id`
- `provider`
- `status`
- `duration_ms`
- `error_code`
- `error_message`

## O que nao deve aparecer em log

- tokens internos
- secrets do Graph
- payload sensivel completo

## Auditoria

Operacoes relevantes sao registradas em trilha propria via `AuditTrailService`.

Casos tipicos auditados:

- criacao, update e delete de evento
- solicitacao de full sync
- solicitacao de incremental sync
- reprocessamento
- reconciliacao relevante com provider

Uso pratico:

- rastrear quem fez a acao
- medir duracao
- correlacionar erro de negocio e erro operacional

## `GET /api/sync-status`

Essa rota e a principal visao operacional HTTP do servico.

Ela resume:

- quantidade de jobs pendentes
- quantidade de jobs falhos
- ultimo job observado
- status por conta com `sync_enabled=true`
- jobs reprocessaveis

## `GET /api/events/{eventId}/telemetry`

Essa rota e a visao operacional por evento para External Partner.

Ela exige consumidor `external_partner` e scope `sync.read`, e nao chama Microsoft Graph em leitura. O objetivo e substituir consultas manuais ao banco durante suporte e diagnostico.

Ela consolida:

- evento base, inclusive soft-deleted;
- `publication`;
- `publication_diagnostics`;
- `event_link`;
- ultimos `sync_jobs` correlacionados ao evento;
- ultimos `integration_errors`;
- ultimos `audit_logs`;
- timeline local ordenada;
- `summary` com `recommended_action`.

Valores de `recommended_action`:

- `none`;
- `wait_for_worker`;
- `reprocess_failed_job`;
- `repair_missing_graph_link`;
- `check_publication_error`;
- `run_range_sync`;
- `event_already_deleted`.

O endpoint sempre sanitiza payloads, mensagens e metadados antes de responder. Nao deve retornar tokens, assinaturas, secrets, headers sensiveis nem stack traces brutos.

## Como detectar falhas comuns

### Scheduler parado

Sinais:

- `last_synced_at` envelhece para varias contas
- `pending_jobs` nao sobe, mas tambem nao aparecem novos jobs recorrentes

### Worker parado

Sinais:

- `pending_jobs` cresce
- jobs nao saem de `pending`

### Conta com erro recorrente

Sinais:

- `account_statuses[].last_job_status = failed`
- `account_statuses[].last_job_error_code` preenchido
- job correspondente aparece em `reprocessable_jobs`

### Leitura desatualizada

Sinais:

- `calendar-view` retorna `items: []` ou dado antigo
- `last_synced_at` antigo
- ultimo job falho ou fila represada

## Runbook operacional curto

### Evento interno nao refletiu no Graph

1. confirme se o evento foi persistido localmente
2. verifique criacao do sync job correspondente
3. confirme se o worker esta processando fila
4. confira erro de integracao ou retries

### Agenda nao atualiza

1. verifique `scheduler`
2. verifique `worker`
3. consulte `GET /api/sync-status`
4. se necessario, acione full ou incremental manual

### Falha de autenticacao interna

1. verifique `INTERNAL_AUTH_CONSUMERS_JSON`
2. confira se o token do cliente e o do ambiente correto
3. confirme scopes

## Recomendacoes de monitoramento

- saude dos containers `scheduler`, `worker`, `redis` e `postgres`
- backlog da fila `sync`
- idade do ultimo job concluido
- idade de `last_synced_at` por conta critica
- taxa de `401`, `403`, `422` e `5xx`


## Diagnostico de publicacao e telemetria

Este documento explica como usar `publication` e `publication_diagnostics` para diagnosticar a publicacao e a sincronizacao de eventos com o Microsoft Graph.

As leituras de evento nao chamam o Microsoft Graph. Os dois blocos sao calculados com dados locais, principalmente `event_links`, `sync_jobs` e `integration_errors`.

## Diferenca entre `publication` e `publication_diagnostics`

`publication` e o resumo publico do estado de publicacao do evento. Ele responde rapidamente se o evento esta pendente, publicado, falhou ou foi retirado no Graph.

`publication_diagnostics` e a telemetria operacional consolidada. Ele mostra como o sistema chegou naquele estado: link Graph encontrado, ultimo job relacionado, erro sanitizado, contagem de historico e flags de inconsistencia.

O campo `state` prioriza o estado do vinculo Graph quando existe `event_link` ativo ou deletado. Por isso um evento pode aparecer com `state=linked` e, ao mesmo tempo, ter `operation_state=failed` para uma atualizacao, cancelamento, resposta ou encaminhamento recente. Nesses casos, o link atual ainda existe, mas a ultima operacao solicitada precisa de atencao.

Use `publication` para tela e decisao simples. Use `publication_diagnostics` para suporte, auditoria e troubleshooting.

## Campos de `publication`

| Campo | Descricao |
| --- | --- |
| `provider` | Provedor da publicacao, normalmente `microsoft_graph`. |
| `status` | Estado resumido da publicacao: `pending`, `processing`, `linked`, `updated`, `failed`, `retrying`, `deleted` ou `not_applicable`. |
| `provider_event_id` | ID oficial do evento no Graph quando existe link ou historico. O valor vem de `event_links.provider_event_id`. |
| `last_synced_at` | Ultimo momento conhecido de sincronizacao/publicacao bem-sucedida. |
| `last_attempted_at` | Ultima tentativa de job relacionada ao evento. |
| `job_id` | ID do ultimo `sync_job` relacionado ao evento quando nao ha link Graph suficiente para resolver sozinho. |
| `job_type` | Tipo do job, por exemplo `graph_event_create`, `graph_event_update`, `graph_event_delete` ou `graph_event_cancel`. |
| `error_code` | Codigo do erro persistido, por exemplo `GRAPH_PERMANENT_ERROR` ou `GRAPH_RATE_LIMITED`. |
| `error_message` | Mensagem de erro sanitizada. Nao deve conter tokens, assinaturas, headers sensiveis ou stack trace bruto. |
| `retryable` | Indica se o erro conhecido pode ser tentado novamente. |

## Campos de `publication_diagnostics`

| Campo | Descricao |
| --- | --- |
| `state` | Estado operacional consolidado do evento. |
| `graph_link_status` | Estado local do link Graph: `linked`, `updated`, `deleted`, `missing` ou `null`. |
| `provider_event_id` | ID oficial do Graph salvo em `event_links.provider_event_id`, quando existir. |
| `last_job_id` | Ultimo job Graph encontrado por `sync_jobs.payload.event_id` ou `sync_jobs.payload.calendar_event_id`. |
| `last_job_type` | Tipo do ultimo job relacionado. |
| `last_job_status` | Status do ultimo job: `pending`, `processing`, `completed`, `failed` ou `null`. |
| `last_attempted_at` | Horario da ultima tentativa relacionada ao evento. |
| `last_success_at` | Horario do ultimo sucesso conhecido. |
| `retry_count` | Quantidade de tentativas/retries conhecidos no ultimo job ou historico local. |
| `error_code` | Codigo de erro operacional mais relevante. |
| `error_message` | Mensagem sanitizada do erro mais relevante. |
| `retryable` | Indica se o erro atual deve permitir nova tentativa. |
| `sync_history_count` | Quantidade de jobs/historico local correlacionado ao evento. |
| `operation_state` | Estado da ultima operacao acionavel: `pending`, `processing`, `failed`, `retrying` ou `null`. |
| `operation_type` | Tipo do ultimo job Graph relacionado, por exemplo `graph_event_update`, `graph_event_cancel`, `graph_event_respond` ou `graph_event_forward`. |
| `operation_job_id` | ID do job da ultima operacao Graph relacionada. |
| `operation_job_status` | Status bruto do job da ultima operacao: `pending`, `processing`, `completed`, `failed` ou `null`. |
| `operation_last_attempted_at` | Horario da ultima tentativa da operacao. |
| `operation_error_code` | Codigo de erro da operacao quando ela esta falha/retryable. |
| `operation_error_message` | Mensagem sanitizada da operacao quando ela esta falha/retryable. |
| `operation_retryable` | Indica se a falha operacional atual permite nova tentativa. |
| `flags` | Alertas locais que indicam ausencia de link/job ou inconsistencia. |

## Estados

| Estado | Significado |
| --- | --- |
| `pending` | Um job Graph foi criado, mas ainda nao comecou a processar. |
| `processing` | O job Graph esta em execucao. |
| `linked` | O evento tem vinculo Graph ativo e `event_links.provider_event_id` esta disponivel. |
| `updated` | O evento tem vinculo Graph ativo e o ultimo estado conhecido indica atualizacao bem-sucedida. |
| `deleted` | O vinculo/evento Graph foi marcado como deletado localmente. |
| `failed` | A ultima tentativa falhou e nao ha retry pendente conhecido. |
| `retrying` | A falha e retryable ou existe tentativa pendente apos erro. |
| `inconsistent` | Os dados locais se contradizem. Exemplo: job `completed` sem `event_link` Graph. |
| `not_applicable` | O evento nao exige publicacao Graph ou nao ha diagnostico aplicavel. |

## Flags

| Flag | Significado |
| --- | --- |
| `orphan` | Evento External Partner sem link Graph e sem job Graph correlacionado. Precisa de investigacao operacional. |
| `missing_graph_link` | Nao existe `event_link` Graph ativo/historico para o evento. |
| `missing_graph_job` | Nao foi encontrado job Graph por `payload.event_id` ou `payload.calendar_event_id`. |
| `completed_job_without_graph_link` | Existe job `completed`, mas nao existe `event_link`. O estado esperado seria ter `provider_event_id`. |
| `pending_operation` | Existe operacao Graph recente aguardando worker, mesmo que o link atual esteja saudavel. |
| `processing_operation` | Existe operacao Graph recente em execucao, mesmo que o link atual esteja saudavel. |
| `failed_operation` | Existe operacao Graph recente com falha nao retryable, mesmo que o link atual esteja saudavel. |
| `retrying_operation` | Existe operacao Graph recente com falha retryable ou retry esperado. |

## Troubleshooting

| Estado | Causa provavel | Acao recomendada |
| --- | --- | --- |
| `pending` | Job criado e aguardando worker. | Verificar `docker compose logs worker` e backlog da fila `sync`. |
| `processing` | Worker esta executando ou job ficou preso em execucao. | Verificar logs do worker e idade do job. Se estiver travado, avaliar reprocessamento operacional. |
| `linked` | Publicacao Graph concluida e link ativo existe. | Nenhuma acao. Use `provider_event_id` para correlacao com Graph. |
| `updated` | Evento publicado e atualizado no Graph. | Nenhuma acao, salvo se dados de tela estiverem defasados; nesse caso validar read model/sync. |
| `deleted` | Link Graph marcado como deletado. | Confirmar se a exclusao era esperada. Para External Partner com participantes, conferir se foi usado DELETE com `force_delete=true` ou `/cancel`. |
| `failed` | Erro permanente Graph, validacao insuficiente ou falha operacional sem retry. | Ler `error_code` e `error_message`, corrigir a causa e reprocessar/atualizar o evento. |
| `retrying` | Erro retryable, rate limit ou tentativa pendente apos falha. | Aguardar backoff/retry ou acionar recuperacao se a causa ja foi corrigida. |
| `inconsistent` | Job completou sem criar/atualizar `event_link`. | Investigar logs do worker e dados de `sync_jobs`; o evento pode precisar de reprocessamento ou reidratacao. |
| `not_applicable` | Evento importado do Outlook, HR System/maintenance window/non_working_day sem publicacao Graph, ou sem telemetria aplicavel. | Confirmar `source_system`. Para External Partner com flag `orphan`, investigar ausencia de job/link. |

Quando `state=linked` ou `state=updated`, confira tambem `operation_state`:

| `operation_state` | Causa provavel | Acao recomendada |
| --- | --- | --- |
| `pending` | PATCH, DELETE, respond, cancel ou forward foi aceito e ainda aguarda worker. | Acompanhar worker/scheduler e consultar novamente o evento. |
| `processing` | Worker esta executando a operacao. | Verificar logs se permanecer assim por muito tempo. |
| `failed` | O link antigo continua valido, mas a ultima operacao falhou. | Corrigir a causa em `operation_error_message` e reprocessar/reenviar a acao adequada. |
| `retrying` | A ultima operacao falhou de forma retryable. | Aguardar backoff ou recuperar rate limit se aplicavel. |
| `null` | Nao ha operacao acionavel pendente/processando/falhada. | Usar `state` e `graph_link_status` como diagnostico principal. |

Em telas administrativas, `summary.has_failed_operation` representa falha ativa. Quando existir um erro de integracao antigo, mas um job posterior tiver concluido com sucesso, a API deve expor `has_residual_failure=true`, `failure_state=residual` e manter `has_failed_operation=false`. Esse caso e historico operacional para auditoria/troubleshooting, nao uma acao imediata de reparo.

## Exemplos

### Evento pendente

```json
{
  "publication": {
    "provider": "microsoft_graph",
    "status": "pending",
    "provider_event_id": null,
    "job_id": "11111111-1111-4111-8111-111111111111",
    "job_type": "graph_event_create"
  },
  "publication_diagnostics": {
    "state": "pending",
    "graph_link_status": "missing",
    "provider_event_id": null,
    "last_job_id": "11111111-1111-4111-8111-111111111111",
    "last_job_type": "graph_event_create",
    "last_job_status": "pending",
    "flags": ["missing_graph_link"]
  }
}
```

### Evento publicado

```json
{
  "publication": {
    "provider": "microsoft_graph",
    "status": "linked",
    "provider_event_id": "AAMkAGExampleGraphEventId",
    "last_synced_at": "2026-04-28T14:10:00-03:00"
  },
  "publication_diagnostics": {
    "state": "linked",
    "graph_link_status": "linked",
    "provider_event_id": "AAMkAGExampleGraphEventId",
    "last_job_status": "completed",
    "operation_state": null,
    "operation_type": "graph_event_create",
    "operation_job_status": "completed",
    "sync_history_count": 1,
    "flags": []
  }
}
```

### Evento publicado com update pendente

```json
{
  "publication_diagnostics": {
    "state": "linked",
    "graph_link_status": "linked",
    "provider_event_id": "AAMkAGExampleGraphEventId",
    "operation_state": "pending",
    "operation_type": "graph_event_update",
    "operation_job_status": "pending",
    "flags": ["pending_operation"]
  }
}
```

### Evento publicado com cancelamento falho

```json
{
  "publication_diagnostics": {
    "state": "linked",
    "graph_link_status": "linked",
    "provider_event_id": "AAMkAGExampleGraphEventId",
    "operation_state": "failed",
    "operation_type": "graph_event_cancel",
    "operation_error_code": "GRAPH_PERMANENT_ERROR",
    "operation_error_message": "Microsoft Graph rejected the cancel request.",
    "operation_retryable": false,
    "flags": ["failed_operation"]
  }
}
```

### Erro permanente Graph

```json
{
  "publication": {
    "provider": "microsoft_graph",
    "status": "failed",
    "error_code": "GRAPH_PERMANENT_ERROR",
    "error_message": "TimeZoneNotSupportedException: A valid TimeZone value must be specified.",
    "retryable": false
  },
  "publication_diagnostics": {
    "state": "failed",
    "graph_link_status": "missing",
    "last_job_status": "failed",
    "error_code": "GRAPH_PERMANENT_ERROR",
    "error_message": "TimeZoneNotSupportedException: A valid TimeZone value must be specified.",
    "retryable": false,
    "flags": ["missing_graph_link"]
  }
}
```

### Timezone invalido

Um timezone invalido como `America/Sao Paulo` deve ser rejeitado por validacao de entrada quando possivel. Se um payload antigo chegou ao Graph antes da validacao, o diagnostico tende a aparecer como:

```json
{
  "publication_diagnostics": {
    "state": "failed",
    "error_code": "GRAPH_PERMANENT_ERROR",
    "error_message": "TimeZoneNotSupportedException: A valid TimeZone value must be specified.",
    "retryable": false
  }
}
```

Use `America/Sao_Paulo`.

### Evento sem `event_link`

```json
{
  "publication_diagnostics": {
    "state": "not_applicable",
    "graph_link_status": "missing",
    "provider_event_id": null,
    "last_job_id": null,
    "flags": ["orphan", "missing_graph_link", "missing_graph_job"]
  }
}
```

Para `source_system=external_partner`, esse caso merece investigacao porque o evento deveria ter job ou link de publicacao.

### Job completed sem link

```json
{
  "publication_diagnostics": {
    "state": "inconsistent",
    "graph_link_status": "missing",
    "last_job_status": "completed",
    "flags": ["completed_job_without_graph_link", "missing_graph_link"]
  }
}
```

Esse estado indica que o job terminou, mas o vinculo Graph nao foi persistido. Verifique os logs do worker no horario do job.

### Evento deletado

```json
{
  "publication": {
    "provider": "microsoft_graph",
    "status": "deleted",
    "provider_event_id": "AAMkAGExampleGraphEventId"
  },
  "publication_diagnostics": {
    "state": "deleted",
    "graph_link_status": "deleted",
    "provider_event_id": "AAMkAGExampleGraphEventId",
    "flags": []
  }
}
```

### Evento importado direto do Outlook

Eventos criados diretamente no Outlook continuam sendo fonte externa e normalmente entram como `source_system=microsoft_graph`. Eles podem ter `publication_diagnostics.state=not_applicable`, porque nao exigem job de publicacao do External Partner. O identificador Graph oficial continua sendo `event_links.provider_event_id`.

## Consultas uteis

```http
GET /api/events/{id}
```

Use para diagnosticar um evento especifico. Retorna `publication` e `publication_diagnostics`.

```http
GET /api/events
```

Use para listar eventos com filtros locais. Retorna diagnostico sem chamada Graph.

```http
GET /api/calendar-view
```

Use para grade de calendario baseada no read model local. Nao executa sync nem reidratacao automaticamente.

```http
GET /api/sync-status
```

Use para diagnostico por conta/job. Esse endpoint mostra saude da sincronizacao por conta, nao o estado de publicacao de um evento especifico.

## Comandos uteis

Logs do worker:

```powershell
docker compose logs worker
```

Logs do scheduler:

```powershell
docker compose logs scheduler
```

Rodar incremental para todas as contas habilitadas:

```powershell
docker compose exec app php artisan sync:incremental-all
```

Reidratar eventos incompletos em modo seguro:

```powershell
docker compose exec app php artisan graph:rehydrate-incomplete-events --owner-email=owner@example.test --from=2026-04-28 --to=2026-04-29 --dry-run
```

Aplicar reidratacao:

```powershell
docker compose exec app php artisan graph:rehydrate-incomplete-events --owner-email=owner@example.test --from=2026-04-28 --to=2026-04-29 --apply
```

Sincronizar snapshot organizacional:

```powershell
docker compose exec app php artisan graph:sync-organization-groups
```

## Cuidados operacionais

- Leituras de evento nao chamam Microsoft Graph.
- O diagnostico e derivado do banco local; se o worker ou scheduler estiver parado, ele pode ficar defasado.
- Jobs antigos sem `payload.event_id` ou `payload.calendar_event_id` podem nao ser correlacionados ao evento.
- Mensagens de erro sao sanitizadas e nao devem expor tokens, secrets, headers sensiveis ou payload bruto Graph.
- `event_links.provider_event_id` e o ID oficial do Microsoft Graph.
- `external_reference` nao deve ser usado como ID oficial do Graph para eventos External Partner vinculados.
- `GET /api/calendar-view` nao faz sync por range automaticamente. Use o endpoint administrativo de range sync antes da leitura quando precisar atualizar um intervalo.


## Reconciliacao operacional

O Reconciliation Engine identifica inconsistências locais entre eventos External Partner, links Graph, jobs, checkpoints e diagnostics. Ele não faz leitura Graph em telas GET e não executa reparo destrutivo.

## Timezone operacional

Findings, alertas, execuções do scheduler, stale detection e auditoria de reconciliação usam timestamps operacionais em UTC. A API serializa esses campos em ISO8601 UTC com `Z`; o painel converte para `VITE_ADMIN_DISPLAY_TIMEZONE`.

Campos funcionais de evento exibidos como evidência (`starts_at`, `ends_at`, `timezone`) continuam representando a semântica do calendário e não são normalizados pela regra operacional.

## Problemas detectados

- `missing_graph_link`: evento External Partner ativo sem link Microsoft Graph ativo.
- `link_deleted_with_active_event`: link marcado como `deleted` enquanto o evento local segue ativo.
- `completed_job_without_graph_link`: job Graph completo sem link Graph persistido.
- `failed_operation`: job/diagnostic com falha ou retry.
- `retrying_too_long`, `pending_too_long`, `processing_stale`: jobs ativos além do limite operacional.
- `graph_payload_limited` e `external_event_incomplete`: evento importado com payload limitado ou incompleto.
- `external_partner_without_publication_job`: evento External Partner sem link e sem job de publicação.
- `event_soft_deleted_but_link_active`: evento local soft-deletado com link Graph ativo.
- `delete_pending_too_long`: exclusão Graph pendente por tempo excessivo.
- `organization_unresolved`: snapshot de equipe/setor pendente, conflito ou não resolvido.
- `timezone_unmapped`: timezone Graph caiu em fallback.
- `sync_checkpoint_missing`: conta sem checkpoint local.
- `sync_checkpoint_expired`: último sync falhou porque o checkpoint delta do Microsoft Graph expirou; a ação segura é `run_full_sync`.
- `incremental_sync_failed`: sync incremental da conta falhou por motivo operacional que exige revisão.
- `graph_auth_failed`: sync falhou por autenticação/autorização Graph.
- `graph_throttled`: sync falhou por limitação Graph/rate limit.
- `last_sync_failed`: falha consolidada de sincronizacao da conta.

## Severidades

- `info`: achado informativo.
- `warning`: requer acompanhamento operacional.
- `error`: precisa ação ou investigação.
- `critical`: risco alto de divergência local/Graph.

## Ações seguras

- `reprocess_failed_job`: cria novo job a partir do último job falho reprocessável.
- `run_full_sync`: agenda full sync da conta para reconstruir o deltaLink sem alterar `event_links` válidos.
- `rehydrate_event`: agenda job `admin_event_rehydrate`.
- `run_range_sync`: agenda sync range para a conta e período do evento.
- `mark_requires_manual_review`: registra que a correção automática não é segura.
- `refresh_publication_diagnostics`: recalcula análise local.

## Scheduler

A reconciliação pode rodar automaticamente pelo Laravel Scheduler. O agendamento usa `calendar:reconcile-events --apply`, respeita limite de lote e usa `withoutOverlapping`.

Variáveis:

- `RECONCILIATION_SCHEDULER_ENABLED=false`
- `RECONCILIATION_SCHEDULER_INTERVAL_MINUTES=15`
- `RECONCILIATION_BATCH_SIZE=500`
- `RECONCILIATION_AUTO_REPAIR_ENABLED=false`
- `RECONCILIATION_STALE_PROCESSING_MINUTES=30`
- `RECONCILIATION_AUTO_REPAIR_CODES=failed_operation,graph_payload_limited`
- `RECONCILIATION_MANUAL_ONLY_CODES=missing_graph_link,event_soft_deleted_but_link_active,completed_job_without_graph_link`

O auto-repair nunca roda por padrão. Mesmo com `--auto-repair`, a execução só dispara ações quando `RECONCILIATION_AUTO_REPAIR_ENABLED=true` e a política central permitir o `finding_code`.

## Lifecycle

Estados persistidos:

- `open`: problema ativo.
- `running_action`: ação segura em execução.
- `resolved`: problema não foi mais detectado.
- `ignored`: finding revisado e ignorado manualmente.
- `failed_repair`: ação segura falhou.
- `reopened`: problema resolvido voltou a aparecer.

Um finding aberto é atualizado sem duplicação. Um finding resolvido que reaparece vira `reopened`. Findings `ignored` não são reabertos automaticamente; o sistema atualiza `last_seen_at` e registra auditoria se o problema persistir.

## Política de auto-repair

`ReconciliationRepairPolicy` centraliza a decisão por código:

- `failed_operation`: permitido apenas quando há job reprocessável.
- `graph_payload_limited`: permitido via reidratação.
- `external_event_incomplete`: permitido via reidratação.
- `missing_graph_link`, `event_soft_deleted_but_link_active` e `completed_job_without_graph_link`: revisão manual.
- `delete_pending_too_long`: revisão manual.

## Ações proibidas No modelo atual

- Recriar evento no Graph sem link confiável.
- Sobrescrever evento local com dados Graph sem correlação segura.
- Usar `external_reference` como fallback para mutação Graph.
- Deletar no Graph sem link ativo.
- Apagar dados locais para mascarar divergência.

## CLI

Dry-run, sem escrita:

```powershell
docker compose exec -T app php artisan calendar:reconcile-events --dry-run --limit=100
```

Persistir findings:

```powershell
docker compose exec -T app php artisan calendar:reconcile-events --apply --limit=100
```

Executar somente ações auto-repairable e safe-to-run:

```powershell
docker compose exec -T app php artisan calendar:reconcile-events --apply --auto-repair --severity=error
```

Filtros disponíveis:

- `--owner-email=`
- `--calendar-account-id=`
- `--event-id=`
- `--from=`
- `--to=`
- `--severity=`
- `--status=open`
- `--only-auto-repairable`
- `--manual-review-only`
- `--json`
- `--limit=`

A saída inclui `scanned`, `created`, `updated`, `resolved`, `reopened`, `ignored_skipped`, `auto_repair_attempted`, `auto_repair_succeeded`, `auto_repair_failed` e `duration_ms`.

## Admin API

- `GET /api/admin/reconciliation/summary`
- `GET /api/admin/reconciliation/alerts`
- `POST /api/admin/reconciliation/alerts/{id}/acknowledge`
- `GET /api/admin/reconciliation/findings`
- `GET /api/admin/reconciliation/findings/{id}`
- `POST /api/admin/reconciliation/events/{eventId}/analyze`
- `POST /api/admin/reconciliation/findings/{id}/run-action`
- `POST /api/admin/reconciliation/findings/{id}/ignore`

Permissões:

- `admin.reconciliation.read`
- `admin.reconciliation.execute`
- `admin.reconciliation.ignore`

## Painel admin

O menu **Reconciliação** exibe cards executivos, status de scheduler e auto-repair, top finding codes, alertas abertos, filtros rápidos e a lista de findings persistidos. Quando scheduler ou auto-repair estiverem desligados por variavel de ambiente, o painel mostra "inativo por configuração". O dashboard principal também mostra findings abertos, críticos, alertas e os motivos objetivos do status geral "Atenção".

Os filtros booleanos da API aceitam `true`, `false`, `1` e `0` em query string. A busca textual faz correspondencia parcial por owner, finding code, acao recomendada e mensagem.

Use **Executar** apenas quando o painel indicar ação segura. Use **Ignorar** para achados revisados manualmente e sem ação necessária.

## Alertas

A base `reconciliation_alerts` registra:

- `critical_findings_detected`
- `auto_repair_failed`
- `scheduler_failed`
- `stale_processing_findings`

Alertas podem ser reconhecidos pelo painel. Integração real com Teams ou email fica fora do modelo atual; a tabela cria a base operacional sem acoplar canal externo.


## Boas praticas

## Boas praticas

### Use `owner_email` como chave funcional

Para fluxos de negocio, prefira `owner_email`. Reserve `calendar_account_id` para contexto tecnico, jobs e operacao interna.

### Use `calendar-view` para tela

Quando o objetivo for montar calendario, prefira `GET /api/calendar-view`. Essa rota foi desenhada para leitura consolidada local.

### Use `events` para detalhe

Quando o objetivo for diagnostico, auditoria funcional ou detalhe canonico do registro, use `GET /api/events`.

### Mantenha `worker` e `scheduler` ativos

Sem esses componentes, o sistema perde o comportamento esperado de producao.

### Use `idempotency_key` em produtores sujeitos a retry

Isso evita duplicidade acidental no write path.

### Trate sync como manutencao de base

O sync serve para manter a base local consistente. Ele nao deve fazer parte do fluxo de renderizacao normal de tela.

## Erros comuns

### Usar JWT Entra incorreto

Sintoma:

- `401` ou `403`

Correcao:

- confira `tenant`, `audience`, vencimento e se o `appid`/`azp` esta mapeado em `INTERNAL_AUTH_CONSUMERS_JSON`
- obtenha tokens apenas via `client_credentials` no backend do sistema consumidor

### Chamar o microservico diretamente do frontend externo

Problema:

- expõe token server-to-server ou credenciais Entra
- permite tentativa de trocar `owner_email`, `calendar_account_id` ou `eventId` no navegador

Correcao:

- use sempre `Frontend externo -> Backend do sistema externo -> Microservico Calendar`
- configure grants por consumidor com `allow_all_accounts=false` e listas de owners, equipes ou setores autorizados

### Chamar endpoint admin com `hr_system`

Sintoma:

- `403 INTERNAL_AUTHORIZATION_FORBIDDEN`

Correcao:

- use o consumidor `external_partner`

### Depender do Graph para leitura

Problema:

- aumenta latencia
- aumenta fragilidade
- ignora o objetivo do read model local

Correcao:

- consulte `calendar-view` e `events`

### Disparar sync por login

Problema:

- sobrecarrega fila e provider
- nao melhora a leitura consolidada

Correcao:

- mantenha o incremental recorrente interno e use sync manual apenas quando necessario

### Ignorar `sync-status`

Problema:

- dificulta diferenciar dado ausente de falha operacional

Correcao:

- use `GET /api/sync-status` como painel rapido de saude

### Enviar `organization` de consumidor nao autorizado

Problema:

- a API rejeita o payload

Correcao:

- apenas `hr_system` pode enviar override organizacional

### Assumir que `items: []` sempre significa erro

Na pratica, pode significar:

- conta bootstrapada sem sync concluido
- janela sem eventos
- filtros restritivos
- falha operacional ainda nao investigada

Correcao:

- cruze a leitura com `sync-status`


## Troubleshooting tecnico

## `vendor/autoload.php` Inexistente

Causa: dependencias PHP nao instaladas.

Solucao:

```bash
docker compose run --rm app composer install
```

## Timeout No Composer Ao Baixar Microsoft Graph

Use timeout maior e limpe pacote parcial:

```bash
docker compose run --rm app composer config process-timeout 2000
docker compose run --rm app composer install
```

Em Windows com Docker, prefira executar Composer dentro do container.

## Composer Local Sem OpenSSL

Causa: PHP local sem `extension=openssl`.

Solucao: habilitar OpenSSL no `php.ini` local ou executar Composer dentro do container.

## `php artisan view:cache` Falha

Causa: o projeto nao possui `resources/views`.

Solucao: nao usar `view:cache` no deploy. Use `optimize:clear`, `config:cache` e `route:cache`.

## Migration Falha Em PostgreSQL Vazio

Verifique:

- Ordem de criacao de tabelas.
- FK apontando para coluna sem primary/unique.
- Self-FK criada antes da tabela existir.
- Indice duplicado.
- SQL especifico de PostgreSQL.

Valide com banco temporario vazio antes de deploy.

## Worker Nao Processa Fila

Verifique:

```bash
docker compose ps
docker compose logs -f worker
docker compose exec app php artisan queue:restart
```

Confirme Redis, fila `sync,default` e variavel `QUEUE_CONNECTION=redis`.

## Scheduler Nao Executa

Verifique:

```bash
docker compose ps
docker compose logs -f scheduler
docker compose exec app php artisan schedule:list
```

## Erro De `APP_KEY`

Gere chave e atualize `.env`:

```bash
docker compose run --rm app php artisan key:generate --show
```

## PostgreSQL Ou Redis Indisponivel

Verifique `.env`, healthchecks e logs:

```bash
docker compose logs -f postgres
docker compose logs -f redis
docker compose ps
```

## Permissao De Logs Ou Storage

Verifique dono/permissao das pastas montadas e se o container consegue escrever em `storage`.

## Swagger Desatualizado

Valide OpenAPI:

```bash
npx.cmd --yes @apidevtools/swagger-cli validate docs/api/openapi.yaml
```

Limpe cache Laravel se necessario:

```bash
docker compose run --rm app php artisan optimize:clear
```

## Frontend Admin Com Erro De Contrato

Verifique:

- resposta real da Admin API no Network;
- schema Zod correspondente;
- `request_id` mostrado no modal de erro;
- se a rota admin esta autenticada e autorizada.

## Microsoft Graph

Verifique:

- tenant correto;
- client id e secret corretos;
- permissoes Graph concedidas;
- consentimento administrativo;
- rate limit;
- logs do worker;
- `integration_errors` e telemetry.
