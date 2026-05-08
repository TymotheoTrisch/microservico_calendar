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
- `admin_users` guarda identidade local, `password_hash` opcional para login local, `entra_object_id`, tenant, email, nome, status e bloqueio temporario;
- `admin_roles`, `admin_role_permissions` e `admin_user_roles` guardam RBAC administrativo;
- `admin_sessions` guarda apenas hash SHA-256 do token de sessao, validade, revogacao, IP e user agent;
- `admin.auth` aceita apenas sessao persistida valida, nao expirada e nao revogada;
- `admin.permission` aplica permissao explicita por rota;
- `POST /api/admin/auth/refresh` renova sessao valida ou dentro da janela `ADMIN_SESSION_REFRESH_GRACE_MINUTES`;
- `POST /api/admin/auth/change-password` conclui o lifecycle de `must_change_password`, com senha atual obrigatoria, politica minima forte, limpeza da flag, auditoria e revogacao das outras sessoes do usuario;
- `/api/admin/security/users`, `/api/admin/security/roles` e `/api/admin/security/sessions` governam usuarios locais, roles e revogacao de sessoes;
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
