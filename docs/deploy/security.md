# Security Hardening

## Visao Geral

O microservico usa autenticacao server-to-server por OAuth2/JWT emitido pelo Microsoft Entra ID. Ele valida localmente o JWT recebido e nao aceita bearer token fixo nem assinatura estatica como autenticacao funcional.

Controles implementados:

- JWT Bearer Entra ID com assinatura RSA validada via JWKS publico;
- validacao de `iss`, `aud`, `tid`, `exp` e `nbf`;
- resolucao do consumidor por `appid` ou `azp` mapeado para `entra_app_id`, com banco como fonte preferencial;
- autorizacao por scope;
- autorizacao por recurso via owner, equipe, setor, origem e operacao;
- allowlist opcional de IP/CIDR por consumidor;
- rate limiting para chamadas autenticadas;
- rate limiting para tentativas invalidas repetidas;
- auditoria persistida das negacoes relevantes;
- sanitizacao de logs, auditoria e mensagens de erro.

## Seguranca do painel administrativo

O painel administrativo usa SSO Microsoft Entra ID para usuarios humanos e RBAC persistido em banco. Esse fluxo e separado da autenticacao machine-to-machine dos consumidores externos.

Controles:

- `POST /api/admin/auth/entra-login` valida token humano Entra via JWKS publico;
- `admin_users` guarda identidade tecnica local/bootstrap, `password_hash`, roles tecnicas, status e bloqueio temporario;
- `admin_roles`, `admin_role_permissions` e `admin_user_roles` guardam RBAC administrativo;
- `admin_sessions` guarda apenas hash SHA-256 do token de sessao, validade, revogacao, IP e user agent;
- `admin.auth` aceita apenas sessao persistida valida, nao expirada e nao revogada; sessoes `entra_calendar_account` reidratam `calendar_accounts` e o perfil atual do banco a cada request;
- `admin.permission` aplica permissao explicita por rota;
- `POST /api/admin/auth/refresh` renova sessao valida ou dentro da janela `ADMIN_SESSION_REFRESH_GRACE_MINUTES`;
- `POST /api/admin/auth/change-password` conclui o lifecycle de `must_change_password`, com senha atual obrigatoria, politica minima forte, limpeza da flag, auditoria e revogacao das outras sessoes do usuario;
- `/api/admin/security/users`, `/api/admin/security/roles` e `/api/admin/security/sessions` governam usuarios locais, roles e revogacao de sessoes;
- `/api/admin/security/calendar-access-profiles` lista perfis atribuiveis a `calendar_accounts` para limitar dados Outlook por propria conta, equipe, setor ou acesso total;
- `POST /api/admin/security/jwt/inspect` diagnostica JWT Entra/Graph ou token de sessao admin sem persistir nem retornar o token bruto;
- o sistema bloqueia a remocao/desabilitacao do ultimo `platform_admin` ativo;
- acoes operacionais usam permissoes dedicadas:
  - `admin.jobs.read` para detalhe de jobs;
  - `admin.jobs.retry` para reprocessamento de jobs falhos;
  - `admin.sync.execute` para sync full, incremental, range e recover por conta;
  - `admin.events.reprocess` para reprocessar ultima operacao falha de evento;
  - `admin.events.rehydrate` para criar job de reidratacao;
  - `admin.events.repair` para avaliar reparo de publicacao, bloqueando reparos inseguros;
- `POST /api/admin/auth/logout` revoga a sessao no banco;
- login, logout e permission denied geram auditoria em `audit_logs`;
- token Entra bruto, token de sessao, client secret e Authorization header nao devem ser logados.

Governanca por conta/calendario:

- `platform_admin` possui leitura e escrita total como role tecnica local/bootstrap; ele nao e perfil de calendario e nao deve aparecer em Contas Outlook.
- Usuarios sem perfil explicito nao recebem acesso a contas Outlook por perfil de calendario.
- `own_read_only` permite ler somente a propria `calendar_accounts.id` autenticada.
- `own_read_write` permite acoes operacionais somente sobre a propria conta.
- Perfis de equipe/setor usam `team_code` e `sector_code` resolvidos na Conta Outlook autenticada; sem snapshot resolvido, o escopo nao e ampliado.
- `calendar_global_access` concede leitura/escrita global de calendario sem transformar a pessoa em `platform_admin`.
- `admin.users.manage` nao autoriza alterar roles nem escopo de calendario. Roles tecnicas exigem `admin.roles.manage`; acesso ao painel e perfil em `calendar_accounts` exigem `admin.calendar_access.manage`.
- A tela de Contas Outlook separa login da conta (`panel_access_enabled` e `panel_access_status`) do perfil de calendario (`calendar_access_profile_id`). Roles tecnicas ficam na tela de acesso local/bootstrap e em roles do painel.
- Alterar `panel_access_enabled`, `panel_access_status` ou `calendar_access_profile_id` revoga sessoes ativas daquela Conta Outlook; bootstrap local `platform_admin` permanece capaz de reabilitar acesso.
- O backend aplica o escopo em endpoints de eventos, telemetry, contas, sync actions e reconciliation. Filtros enviados pelo frontend nao ampliam acesso.
- Falhas `GRAPH_DELTA_TOKEN_EXPIRED` sao operacionais da conta e nao autorizam reparo destrutivo de publicacao. A Admin API deve expor `requires_resync`, `checkpoint_status`, ultimo sync valido e ultima falha sem revelar delta token bruto.

Comandos operacionais:

```powershell
php artisan admin:sync-roles
php artisan admin:bootstrap-user --email=admin@empresa.com --name="Admin Empresa" --password="<senha-forte>" --role=platform_admin --active=1
php artisan admin:list-users
```

## Cadastro de Consumidores

Os consumidores sao persistidos no banco nas tabelas `api_consumers`, `api_consumer_scopes`, `api_consumer_operations` e `api_consumer_grants`. O JWT identifica o App Registration chamador; os grants continuam no servidor. `INTERNAL_AUTH_CONSUMERS_JSON` e bootstrap/fallback emergencial e deve ser sincronizado via CLI.

Estrutura minima:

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
    "capabilities": {
      "organization_override": true
    },
    "allowed_ips": [],
    "allowed_cidrs": []
  }
}
```

Fluxo operacional recomendado:

```powershell
docker compose exec -T app php artisan consumers:sync-from-config --dry-run
docker compose exec -T app php artisan consumers:sync-from-config --apply
docker compose exec -T app php artisan consumers:list
docker compose exec -T app php artisan consumers:show calendar_global
```

Em runtime, se existir consumer persistido para o `entra_app_id`, o banco tem precedencia sobre o JSON. Alteracoes aplicadas pelo comando com `--apply` gravam auditoria em `audit_logs`.

Cada chamada protegida tambem gera auditoria corporativa de autorizacao com `consumer_id`, `entra_app_id`, metodo, rota, operacao, recurso alvo, resultado permitido/negado, motivo da negativa quando existir, `request_id` e timestamp. O token JWT completo, `Authorization`, `client_secret` e headers sensiveis continuam mascarados.

Capabilities opcionais por consumidor:

- `organization_override`: permite que o consumidor envie `organization` nos writes de eventos.

Se a configuracao critica estiver ausente ou invalida, a API protegida responde com `503 INTERNAL_SECURITY_CONFIGURATION_ERROR`.

## Contrato Obrigatorio de Requisicao

Toda rota protegida exige:

```http
Authorization: Bearer <jwt-emitido-pelo-entra>
```

`X-Source-System` pode ser enviado como contexto contratual auxiliar, mas nao e identidade e nao substitui o JWT.

## Swagger Authorize e Tipos de Token

O botao **Authorize** do Swagger injeta `Authorization: Bearer ...` nas chamadas executadas pela UI. O token correto depende da rota:

- API server-to-server (`/api/events*`, `/api/calendar-view`, `/api/sync-status`, `/api/sync*`): use token Entra `client_credentials` do consumidor, com `aud` igual a `ENTRA_EXPECTED_AUDIENCE` e `appid`/`azp` mapeado em `api_consumers.entra_app_id`.
- Admin API (`/api/admin/*`): use token opaco de sessao administrativa retornado por `POST /api/admin/auth/login` ou `POST /api/admin/auth/entra-login`. Esse token nao e JWT e o banco guarda somente `token_hash`.
- Login humano SSO admin: o frontend obtem token interativo via MSAL e envia para `POST /api/admin/auth/entra-login`; o backend emite sessao admin local. Esse token humano nao deve ser usado diretamente nas rotas operacionais.
- Microsoft Graph direto: token para `https://graph.microsoft.com`; serve para chamadas ao Graph fora deste microservico e nao autentica a API interna.

Para diagnostico seguro, use `POST /api/admin/security/jwt/inspect` ou a tela **Seguranca > Tokens**. A inspecao decodifica claims de JWT sem validar assinatura e tenta mapear consumer/admin local; ela nao substitui os middlewares reais de autenticacao.

## Como Validar Manualmente

1. Solicite token no Entra ID usando `client_credentials`.
2. Use `scope=api://calendar-global-api/.default`.
3. Envie o token em `Authorization`.

```http
Authorization: Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiIs...
X-Source-System: calendar_global
```

## Rotacao de Credenciais

A rotacao agora acontece no Microsoft Entra ID:

1. crie um novo client secret no App Registration consumidor;
2. atualize o backend consumidor;
3. valide chamadas por `request_id`, `consumer_id` e `source_system`;
4. remova ou expire o client secret antigo no Entra.

Nao reutilize o mesmo App Registration ou secret entre consumidores e ambientes.

## Rate Limiting e Abuso

Controles ativos:

- limite por consumidor + metodo + rota para chamadas autenticadas;
- limite por IP + metodo + rota + tipo de falha para tentativas invalidas.

Casos auditados:

- authorization ausente ou malformado;
- JWT malformado;
- assinatura JWT invalida;
- audience, issuer ou tenant invalidos;
- token expirado ou ainda nao valido;
- token sem `appid`/`azp`;
- App Registration nao mapeado;
- consumer desabilitado;
- origem fora da allowlist;
- scope insuficiente;
- consumidor fora da allowlist da rota;
- rate limit excedido.

## Auditoria

Falhas de seguranca relevantes sao gravadas em `audit_logs` com:

- `operation_type`, por exemplo `jwt_validated`, `jwt_invalid_signature`, `jwt_invalid_audience`;
- `entity_type=api_request`;
- `status=success` ou `blocked`;
- `error_code`;
- `request_id`;
- `correlation_id`;
- `source_system`;
- metadados sanitizados de metodo, rota, IP e user-agent.

Nao sao persistidos em claro:

- bearer token;
- Authorization header;
- client secret;
- Graph secrets;
- payloads sensiveis completos.

## Logs e Sanitizacao

O sanitizer mascara chaves contendo, entre outras:

- `authorization`
- `token`
- `signature`
- `secret`
- `secret_key`
- `client_secret`
- `private_key`
- `credential`
- `password`
- `api_key`

Tambem mascara padroes textuais como:

- `Bearer ...`
- `client_secret=...`
- `X-Request-Signature=...`

## Troubleshooting Rapido

`INTERNAL_AUTHENTICATION_REQUIRED`

- faltou `Authorization`

`INTERNAL_AUTHENTICATION_MALFORMED`

- `Authorization` nao esta em formato Bearer

`ENTRA_JWT_INVALID_SIGNATURE`

- assinatura invalida, `kid` nao encontrado ou token nao emitido pelo tenant esperado

`ENTRA_JWT_INVALID_AUDIENCE`

- `aud` nao bate com `ENTRA_EXPECTED_AUDIENCE`

`ENTRA_JWT_INVALID_ISSUER` ou `ENTRA_JWT_INVALID_TENANT`

- token veio de tenant diferente de `ENTRA_TENANT_ID`

`ENTRA_JWT_EXPIRED`

- token expirou; solicite novo token ao Entra

`ENTRA_JWT_MISSING_APPID`

- token nao possui `appid` nem `azp`

`ENTRA_JWT_CONSUMER_NOT_MAPPED`

- `appid`/`azp` nao esta configurado como `entra_app_id`

`ENTRA_JWT_CONSUMER_DISABLED`

- consumer interno esta desabilitado

`INTERNAL_AUTHORIZATION_SCOPE_REQUIRED`

- escopo insuficiente no consumer interno

`INTERNAL_AUTHORIZATION_CONSUMER_FORBIDDEN`

- consumidor, origem ou recurso nao autorizado

`INTERNAL_RATE_LIMIT_EXCEEDED`

- excesso de chamadas ou abuso repetido
