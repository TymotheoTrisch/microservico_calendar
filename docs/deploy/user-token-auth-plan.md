# Plano de autenticacao operacional sem Entra M2M

## Hardening antes dos commits finais

Antes de fechar os commits desta feature, executar:

- `docs/planning/operational-auth-hardening-plan.md`
- `docs/planning/operational-auth-hardening-checklist.md`

Esses documentos cobrem refresh atomico, expiracao absoluta, revalidacao de permissoes, rate limit dos endpoints de auth, eficiencia de sessao, resiliencia Entra e limpeza de sessoes.

## Objetivo

Replanejar a autenticacao das rotas operacionais para remover a obrigatoriedade de Microsoft Entra ID M2M (`client_credentials`) e passar a usar tokens opacos emitidos pelo proprio microservico.

O objetivo pratico e permitir que sistemas confiaveis, como Home Office e Calendar Global, chamem o microservico com credenciais locais gerenciadas pelo proprio servico, sem exigir configuracao M2M no Entra e sem exigir login individual dos funcionarios afetados.

## Decisao arquitetural

O microservico tera autenticacao operacional propria.

Modelo alvo:

- integracoes confiaveis usam `credential_id + client_secret` local do microservico;
- o secret e salvo somente como hash;
- a integracao chama `POST /api/auth/token`;
- o microservico emite token opaco de sessao com TTL;
- a integracao usa `Authorization: Bearer <token_do_microservico>` nas rotas operacionais;
- `X-Source-System` segue como contexto contratual, nao como identidade;
- permissoes de lideres e operadores nao dependem de `source_system`; Home Office e Calendar Global podem receber os mesmos grants para criar, atualizar e deletar eventos em calendarios de terceiros;
- Microsoft Graph continua separado e e chamado apenas pelo backend do microservico;
- Microsoft Entra humano fica opcional/futuro para uso humano em `POST /api/auth/entra-login`;
- painel admin continua separado em `/api/admin/*`.

Isso nao e Microsoft Entra M2M. E autenticacao local de integracao confiavel.

## Estado atual validado no codigo

Rotas publicas:

- `GET /api/health/live`
- `GET /api/health/ready`

Rotas administrativas:

- prefixo `/api/admin/*`;
- usam `admin.auth` e `admin.permission`;
- login local/bootstrap e SSO Entra humano emitem token opaco persistido por hash em `admin_sessions`.

Rotas operacionais atuais:

- `POST /api/events`
- `PATCH /api/events/{eventId}`
- `DELETE /api/events/{eventId}`
- `GET /api/events`
- `GET /api/events/{eventId}`
- `GET /api/calendar-view`
- `GET /api/events/{eventId}/telemetry`
- `POST /api/events/{eventId}/respond`
- `POST /api/events/{eventId}/cancel`
- `POST /api/events/{eventId}/forward`
- `GET /api/sync-status`
- `DELETE /api/sync/accounts/{calendarAccountId}`
- `POST /api/sync/accounts/{calendarAccountId}/full`
- `POST /api/sync/accounts/{calendarAccountId}/incremental`
- `POST /api/sync/accounts/{calendarAccountId}/range`
- `POST /api/sync/accounts/{calendarAccountId}/recover`
- `POST /api/sync/jobs/{syncJobId}/reprocess`

Essas rotas operacionais agora usam:

- `operational.auth`;
- `internal.origin`;
- `internal.rate_limit`;
- `internal.audit`;
- `internal.consumer`;
- `internal.scope`;
- `internal.operation`;
- `sync.admin` deixou de ser middleware obrigatorio das rotas `/api/sync*`; a restricao ficou em `internal.scope:sync.admin` + `internal.operation:sync.*`.

O acoplamento operacional ao Entra M2M foi removido:

- `AuthenticateOperationalRequest` resolve somente sessoes locais;
- resolver e validador Entra M2M operacionais foram removidos.

## O que reaproveitar

Reaproveitar:

- `api_consumers` como cadastro logico da integracao confiavel;
- `api_consumer_scopes` para permissoes amplas como `events.read`, `events.write`, `sync.read`, `sync.admin`;
- `api_consumer_operations` para operacoes finas como `events.create`, `events.update`, `events.delete`;
- `api_consumer_grants` para escopo por owner, equipe, setor e origem de evento;
- `ConsumerAuthorizationService` como base para autorizacao por recurso;
- `ConsumerRegistry` como base para resolver integracoes cadastradas;
- `AuditConsumerRequest` e `ConsumerSecurityAuditService` como base de auditoria;
- `ApplyInternalRateLimit` como base de rate limit;
- padrao de `admin_sessions` para token opaco salvo por hash.

## O que deprecar depois da migracao

Deprecar/remover apenas apos modo novo estar homologado:

- necessidade de `entra_app_id` para Home Office e Calendar Global;
- scripts e documentos que instruem Home Office a obter `client_credentials` no Entra;
- textos que tratam `Authorization: Bearer <jwt_entra>` como unico modelo operacional.

## Modelo de dados recomendado

Recomendacao: reaproveitar `api_consumers` e adicionar tabelas complementares.

Motivo:

- `api_consumers` ja representa a identidade logica da integracao;
- scopes, operations e grants ja existem e sao bem alinhados ao problema;
- os testes existentes ja validam autorizacao por recurso com esse modelo;
- criar uma familia totalmente nova duplicaria regras que ja funcionam.

Adicionar:

```text
api_consumer_credentials
- id
- api_consumer_id
- credential_id
- secret_hash
- secret_hint
- status: active | revoked
- expires_at
- rotated_at
- last_used_at
- created_by
- revoked_at
- revoked_reason
- created_at
- updated_at

auth_sessions
- id
- token_hash
- subject_type: trusted_service | calendar_account
- subject_id
- api_consumer_id nullable
- calendar_account_id nullable
- source_system nullable
- auth_mode: trusted_application | trusted_application_user | bootstrap
- permissions json nullable
- scopes json nullable
- actor_metadata json nullable
- issued_at
- expires_at
- refresh_expires_at
- revoked_at
- revoked_reason
- last_seen_at
- ip_address
- user_agent
- created_at
- updated_at
```

`api_consumers.entra_app_id` pode ficar nullable em uma migration futura. Na transicao, pode permanecer preenchido por compatibilidade, mas nao deve ser requisito para integracao local.

## Fundacao implementada em 2026-06-04

Esta fase implementou a base e migrou leitura, escrita principal, acoes Graph e telemetry operacional para modo dual:

- `GET /api/events`;
- `GET /api/events/{eventId}`;
- `GET /api/calendar-view`;
- `GET /api/sync-status`;
- `POST /api/events`;
- `PATCH /api/events/{eventId}`;
- `DELETE /api/events/{eventId}`;
- `POST /api/events/{eventId}/respond`;
- `POST /api/events/{eventId}/cancel`;
- `POST /api/events/{eventId}/forward`;
- `GET /api/events/{eventId}/telemetry`.

Status apos fechamento da migracao operacional: `/api/sync*` aceita token local; `internal.auth`, classes M2M operacionais e resolver legado foram removidos.

Arquivos adicionados:

- `config/app_auth.php`;
- migration `2026_06_04_120000_create_operational_auth_tables.php`;
- models `ApiConsumerCredentialModel` e `AuthSessionModel`;
- DTOs `OperationalActor`, `AuthSession` e `ServiceCredentialPlaintext`;
- services `ServiceCredentialHasher`, `AuthTokenGenerator`, `AuthSessionTokenService` e `OperationalPermissionResolver`;
- testes `OperationalAuthFoundationTest`.

Comandos adicionados:

```bash
php artisan auth:service-credentials:create calendar_global --json
php artisan auth:service-credentials:list
php artisan auth:service-credentials:list calendar_global
php artisan auth:service-credentials:revoke <credential_id> --reason=rotation
php artisan auth:sessions:list
```

`auth:service-credentials:create` e o unico ponto que exibe `client_secret`, e apenas no momento da criacao. Listagens exibem `secret_hint`, nunca o secret ou `secret_hash`.

## Rotas planejadas

Rota alvo de autenticacao operacional:

```text
POST /api/auth/token
```

Grants:

```text
trusted_application
trusted_application_user
```

Rotas globais auxiliares de sessao operacional:

```text
POST /api/auth/token
POST /api/auth/refresh
POST /api/auth/logout
GET  /api/auth/me
```

Status atual: `/api/auth/token` existe com `grant_type=trusted_application` e `grant_type=trusted_application_user`. `/api/auth/service-login` permanece como alias legado/deprecated. `trusted_application_user` valida a credencial da integracao, valida o token Microsoft/Entra do usuario, resolve `calendar_accounts` e emite token local com permissoes do perfil de calendario. As rotas operacionais de leitura, escritas principais, acoes Graph, telemetry e `/api/sync*` ja aceitam o token local em modo dual.

Rota futura/opcional:

```text
POST /api/auth/entra-login
```

Nao misturar com:

```text
/api/admin/auth/*
```

O painel admin continua com fluxo proprio e independente.

### `POST /api/auth/token`

Status: implementado para `grant_type=trusted_application`. As rotas operacionais aceitam esse token somente dentro dos grants tecnicos explicitos; escrita, acoes Graph e sync administrativo ficam bloqueados por padrao para `trusted_application`.

Payload:

```json
{
  "grant_type": "trusted_application",
  "credential_id": "home_office-xxxxxxxxxxxxxxxx",
  "client_secret": "<secret>",
  "source_system": "home_office"
}
```

`POST /api/auth/service-login` chama internamente a mesma logica com `grant_type=trusted_application` e fica apenas como alias legado/deprecated.

Resposta:

```json
{
  "data": {
    "token": "<token_opaco_do_microservico>",
    "expires_at": "2026-06-04T20:00:00Z",
    "source_system": "home_office",
    "consumer_id": "home_office",
    "scopes": ["events.read", "events.write"],
    "operations": ["events.create", "events.read", "events.update", "events.delete"]
  }
}
```

## Middlewares planejados

Criar camada nova neutra:

```text
app.auth
app.source
app.permission:events.read
app.permission:events.write
app.operation:events.create
app.operation:events.update
app.operation:events.delete
app.audit
```

Ator resolvido:

```text
OperationalActor
- type: trusted_service | calendar_account
- source_system como contexto/auditoria, nao como fronteira de permissao
- consumer_id nullable
- integration_id nullable
- calendar_account_id nullable
- email nullable
- scopes
- operations
- resource_policy
- actor_metadata
```

## Permissoes de lideres e operadores

As permissoes operacionais de lideres devem ser iguais no Home Office e no Calendar Global.

Regra:

- a aplicacao de origem nao define se pode operar calendario proprio ou de terceiros;
- o microservico define isso por scopes, operations e grants;
- ambas as aplicacoes podem executar `POST`, `PATCH` e `DELETE` em calendarios de outros funcionarios se a integracao/ator tiver permissao;
- `source_system` continua util para auditoria, classificacao funcional do evento e rastreabilidade, mas nao amplia nem reduz permissao por si so.

## Requisito de operacao sem login do funcionario

Home Office e Calendar Global podem operar calendarios de funcionarios sem login individual dos funcionarios afetados.

Fluxo obrigatorio:

1. Lider cria ou altera um item na aplicacao de origem.
2. Backend da aplicacao autentica no microservico com `POST /api/auth/token`.
3. Backend da aplicacao chama rota operacional com token local.
4. Payload informa funcionario alvo, operacao, contexto de negocio e auditoria do ator/lider.
5. Microservico valida token, source, scope, operation e escopo do calendario alvo.
6. Microservico cria, atualiza ou remove evento no calendario Outlook do funcionario.
7. Funcionario alvo nao precisa sessao ativa.

Campos de auditoria recomendados no payload ou metadata:

- `actor_email`
- `actor_name`
- `actor_id`
- `leader_email`
- `source_request_id`
- `reason`
- `schedule_id`
- `period_id`

Esses campos nao autenticam a chamada. A autenticacao vem do token local da integracao confiavel e a autorizacao vem dos grants/permissoes do microservico.

## Migracao segura

Fase 0: diagnostico e documentacao.

Fase 1: criar migrations/configs/DTOs/services/comandos sem trocar rotas. Concluida como fundacao.

Fase 2: implementar resolver local e `/api/auth/token`.

Fase 3: implementar `app.auth` para rotas de sessao local.

Fase 4: criar testes com token local.

Fase 5: colocar rotas operacionais em modo dual temporario. Concluido para leitura, escrita, acoes Graph, telemetry e sync administrativo:

```env
APP_AUTH_DRIVER=local_session
```

Fase 6: migrar Home Office e Calendar Global para `/api/auth/token`.

Fase 7: desabilitar legado nas rotas operacionais. Validado:

```env
```

Fase 8: proxima fase. Remover dependencias, classes e docs M2M das rotas operacionais depois de homologacao em ambiente real.

## Criterios de aceite

- Health continua publico.
- Rotas operacionais sem token retornam `401`.
- `service-login` valido cria sessao local.
- Secret invalido retorna `401`.
- Secret nunca e persistido em texto puro.
- Token expirado retorna `401`.
- Token revogado retorna `401`.
- `refresh` rotaciona sessao.
- `logout` revoga sessao.
- Home Office cria, atualiza e deleta evento em calendario de terceiro conforme grants.
- Calendar Global cria, atualiza e deleta evento em calendario de terceiro conforme grants.
- `X-Source-System` divergente retorna `403`.
- Operacao fora do grant retorna `403`.
- Calendario fora do escopo retorna `403`.
- Auditoria registra integracao, origem, calendario alvo e ator/lider informado pela aplicacao quando existir.
- Admin continua separado e funcional.

## Decisoes pendentes respondidas

1. Reaproveitar `api_consumers` ou criar `trusted_integrations`?
   - Recomendacao: reaproveitar `api_consumers` e adicionar `api_consumer_credentials` + `auth_sessions`.

2. Token local sera opaco ou JWT?
   - Recomendacao: opaco em banco, com `token_hash`, para revogacao simples.

3. TTL inicial sugerido?
   - Recomendacao atual: 480 minutos para integracoes, configuravel por `APP_AUTH_SESSION_TTL_MINUTES`.

4. Refresh rotaciona token ou estende sessao?
   - Recomendacao: rotaciona token e revoga a sessao anterior.

5. Como gerar e rotacionar client_secret?
   - Via comando/admin panel: gerar uma vez, mostrar apenas no momento da criacao, salvar hash, permitir criar novo secret e revogar antigo.

6. Onde configurar Home Office e Calendar Global no painel?
   - Tela administrativa de consumidores/integracoes, hoje ja existe como base em `/api/admin/consumers`; deve evoluir para gerenciar credenciais e grants equivalentes por lider/operador.

7. Como representar actor/leader das aplicacoes?
   - Como metadata auditavel no payload, nunca como autenticacao. A permissao real vem dos grants do microservico.

8. Quais rotas testar primeiro?
   - `POST /api/events`, `PATCH /api/events/{eventId}`, `DELETE /api/events/{eventId}`, `GET /api/events`, `GET /api/calendar-view`.

9. O que fica do M2M antigo durante transicao?
   - Nada no pipeline operacional; Entra humano, admin SSO e Graph permanecem separados.

10. Como o M2M operacional foi desligado?
   - O fallback, o resolver, o validador e a configuracao operacional Entra foram removidos; Entra humano/admin e Graph permanecem.
