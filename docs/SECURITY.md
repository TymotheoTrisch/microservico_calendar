# Seguranca

Documento central de seguranca. Consolida principios, autenticacao, autorizacao, consumidores, tokens, rate limiting, auditoria, sanitizacao, Microsoft Graph e checklist de producao segura.


## Principios e checklist executivo

## Principios

- Tokens e secrets nao devem ser persistidos ou registrados em texto claro.
- A autorizacao vem de ator, perfil, scopes, operations e grants.
- `source_system` e contexto de origem e auditoria; nao substitui permissao.
- Rotas administrativas e operacionais usam autenticacao separada.
- Falhas de credencial devem ser genericas para reduzir enumeracao.
- Logs, auditoria e telemetria devem manter `request_id` e dados sanitizados.

## Ambiente

Em producao:

```env
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:...
```

O `.env` real fica fora do Git. Arquivos `*.example` usam placeholders e devem ser revisados antes do deploy.

## Autenticacao Admin

A Admin API usa sessao administrativa opaca. O login local/bootstrap existe para primeira carga e emergencia; login Microsoft Entra humano troca token Microsoft por sessao administrativa local. Permissoes administrativas sao validadas por rota.

## Autenticacao De Consumers

Consumers confiaveis usam `credential_id + client_secret` para obter token opaco local em `/api/auth/token`. O backend persiste apenas hash do secret e hash do token de sessao. O token opaco, e nao o token Microsoft, deve ser usado como bearer nas APIs operacionais.

## Trusted Applications

Grants suportados:

- `trusted_application`: integracao tecnica com credencial local.
- `trusted_application_user`: aplicacao confiavel agindo em nome de usuario humano validado por Microsoft Entra.

O refresh operacional usa transacao, revoga o token anterior e revalida consumer, conta, perfil e permissoes atuais.

## Grants, Scopes E Operations

- Scopes definem capacidades amplas, como leitura, escrita, sync e telemetry.
- Operations definem a acao concreta permitida.
- Grants limitam recursos por conta, usuario, equipe, setor ou origem de evento.
- Filtros enviados pelo frontend ou consumer apenas restringem acesso; nao ampliam permissao.

## Rate Limiting

Rate limits de auth usam hash de IP e hash de identidade sensivel, sem token bruto em chave de cache. Existem testes cobrindo esse comportamento para refresh operacional e login Entra admin.

## Endpoint Administrativo De Token Operacional

O teste administrativo de token operacional fica disponivel no painel de
producao para usuarios com permissao `admin.tokens.manage`:

```env
ADMIN_OPERATIONAL_TOKEN_TEST_ENABLED=true
ADMIN_OPERATIONAL_TOKEN_TEST_BLOCKED_ENVIRONMENTS=
```

Esse endpoint existe para suporte interno controlado, exige permissao
administrativa, aplica rate limit e auditoria, e nao deve substituir o fluxo
real do sistema integrador. Para desligar a ferramenta em uma janela especifica,
configure `ADMIN_OPERATIONAL_TOKEN_TEST_ENABLED=false`.

## Sanitizacao

Dados sensiveis devem ser retirados ou mascarados antes de logs, auditoria, telemetria e responses:

- `Authorization`
- `client_secret`
- `id_token`
- `access_token`
- `refresh_token`
- `password`
- `secret`
- token opaco
- hashes sensiveis

## Auditoria E Rastreabilidade

Auditoria registra sucesso, falha, ator, entidade, status e metadados sanitizados. `event_links`, `sync_jobs`, `integration_errors` e reconciliation findings formam a trilha de diagnostico entre evento local, provider e operacao assincrona.

## Banco E Infraestrutura

- PostgreSQL deve usar volume persistente, credenciais fortes e backup validado.
- Redis deve ser protegido, preferencialmente com senha e volume persistente quando usado para filas/cache.
- Workers e scheduler rodam em processos/containers separados.
- Nginx/proxy deve operar com TLS no servidor real.
- Logs devem ser revisados para ausencia de token/secret.

## Checklist Seguro De Producao

- `APP_ENV=production`.
- `APP_DEBUG=false`.
- `APP_KEY` forte.
- `.env` fora do Git.
- PostgreSQL e Redis persistentes.
- `ADMIN_OPERATIONAL_TOKEN_TEST_ENABLED=true`, quando a operacao precisar da
  tela de teste auth usuario em producao.
- TLS/proxy configurado.
- Backup e restore testados.
- Workers e scheduler ativos.
- `queue:restart` apos deploy.
- OpenAPI validado.
- Logs sem secrets.


## Hardening detalhado

## Visao Geral

As rotas operacionais usam autenticacao local de integracao confiavel, com token opaco emitido pelo proprio microservico. JWT Entra M2M de consumidor nao e aceito.

No modelo atual, o microservico nao confia em `X-Source-System` como identidade e nao usa token Microsoft Graph como token da API. Integracoes como HR System usam `credential_id + client_secret` local para obter sessao em `POST /api/auth/token`; o secret e salvo apenas como hash.

Permissoes de lideres/operadores devem ser equivalentes entre HR System e External Partner. `source_system` e contexto/auditoria, nao fronteira de permissao. Criar, atualizar e deletar eventos em calendarios de terceiros depende de scopes, operations e grants no microservico.

Fundacao implementada e validada: credenciais locais ficam em `api_consumer_credentials` com `secret_hash`; sessoes ficam em `auth_sessions` com `token_hash`. `GET /api/events`, `GET /api/events/{eventId}`, `GET /api/calendar-view`, `GET /api/sync-status`, escritas principais (`POST/PATCH/DELETE /api/events`), acoes Graph (`respond`, `cancel`, `forward`), telemetry operacional e rotas administrativas `/api/sync*` aceitam token local. JWT Entra M2M de consumidor nao e aceito nas rotas operacionais.

`POST /api/auth/token` e a rota alvo de emissao de token operacional. O grant `trusted_application` autentica `credential_id + client_secret + source_system`, emite token opaco e registra auditoria segura. Use sempre o endpoint operacional atual. O service nao retorna `secret_hash`, `token_hash`, secret bruto, nem token em auditoria. Falhas de credencial usam mensagem generica para nao revelar se o `credential_id` existe.

O grant `trusted_application_user` valida tambem a identidade Microsoft/Entra do lider/usuario no microservico, resolve `calendar_accounts` por `entra_object_id + entra_tenant_id` ou `owner_email` normalizado e deriva permissoes de `calendar_access_profile_id`. O microservico nao deve confiar em `actor_email`, `leader_email`, `X-Source-System` ou payload como prova de identidade.

Nas escritas principais de eventos, a autorizacao e por ator e calendario alvo: o perfil do lider/operador define se ele pode criar, atualizar ou deletar na propria conta, equipe, setor ou todos. `source_system` continua em auditoria e semantica funcional, mas nao e fronteira primaria de permissao. Tokens locais `trusted_application` tecnicos sao bloqueados para escrita por padrao, salvo grant tecnico explicito futuro.

As rotas `GET /api/auth/me`, `POST /api/auth/refresh` e `POST /api/auth/logout` validam o token opaco contra `auth_sessions`. O refresh usa transacao e bloqueio da sessao antiga, rotaciona o token uma unica vez, revalida o ator e nunca ultrapassa `absolute_expires_at`; logout revoga apenas a sessao atual. Auditoria registra ids de sessao/consumer e contexto seguro, nunca token bruto, `token_hash`, secrets ou hashes.

Controles operacionais ativos:

- token opaco de sessao validado por hash;
- autorizacao por scope, operacao e grants persistidos;
- validacao de contexto `X-Source-System`;
- rate limiting, auditoria e sanitizacao.
- rate limiting para tentativas invalidas repetidas;
- rate limiting dedicado para login e refresh operacional;
- limite absoluto por cadeia de sessao;
- limpeza agendada de sessoes expiradas/revogadas antigas;
- auditoria persistida das negacoes relevantes;
- sanitizacao de logs, auditoria e mensagens de erro.

Controles implementados para o modelo local:

- credenciais locais por integracao;
- `client_secret_hash` em banco, nunca secret bruto;
- token operacional opaco salvo apenas como `token_hash`;
- TTL e refresh com rotacao;
- revogacao por sessao e por credencial;
- scopes, operations e grants reaproveitados de `api_consumers*`;
- auditoria com `consumer_id`, `source_system`, `auth_mode`, alvo e metadados de ator informados pelo consumidor.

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
- `/api/admin/security/roles` e `/api/admin/security/sessions` governam roles e revogacao de sessoes;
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
- `own_write_team_read` concede leitura da equipe com escrita restrita a propria conta, sem transformar a pessoa em `platform_admin`.
- `global_read_write` concede leitura e escrita sobre todas as Contas Outlook como perfil funcional de calendario. Use somente para operadores que devem atuar fora de propria/equipe/setor; ele nao concede roles tecnicas locais.
- Roles tecnicas exigem `admin.roles.manage`; acesso ao painel e perfil em `calendar_accounts` exigem `admin.calendar_access.manage`.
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

## Cadastro de Consumidores e Integracoes

Os consumidores sao persistidos no banco nas tabelas `api_consumers`, `api_consumer_scopes`, `api_consumer_operations` e `api_consumer_grants`.

No modelo atual, o JWT identifica o App Registration chamador por `entra_app_id`. No modelo atual, `api_consumers` deve representar a integracao confiavel local e uma tabela complementar de credenciais deve guardar `credential_id` e `client_secret_hash`.

`INTERNAL_AUTH_CONSUMERS_JSON` deve permanecer apenas como bootstrap/fallback de bootstrap. A gestao operacional principal pode ser feita pelo painel administrativo em **Consumers e grants**, incluindo criacao de novos consumers/source systems, scopes, operations, grants e credenciais locais. O `client_secret` de uma credencial local e exibido apenas na criacao; depois ficam disponiveis somente `credential_id`, status, hint e metadados seguros.

Estrutura minima:

```json
{
  "hr_system": {
    "consumer_id": "hr_system",
    "entra_app_id": "APP_ID_DO_hr_system",
    "source_system": "hr_system",
    "enabled": true,
    "scopes": ["events.read", "events.write", "sync.read"],
    "allow_all_accounts": true,
    "allowed_event_sources": ["hr_system"],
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
docker compose exec -T app php artisan consumers:show external_partner
```

Em runtime, se existir consumer persistido para o `entra_app_id`, o banco tem precedencia sobre o JSON. Alteracoes aplicadas pelo comando com `--apply` gravam auditoria em `audit_logs`.

Novos consumers persistidos podem acessar rotas operacionais protegidas sem mudanca de codigo quando estiverem ativos, autenticados por token opaco local e possuirem os scopes, operations e grants exigidos pela rota. `source_system` continua sendo contexto/contrato e auditoria; a fronteira primaria de permissao permanece em scopes, operations e grants.

Cada chamada protegida tambem gera auditoria corporativa de autorizacao com `consumer_id`, `entra_app_id`, metodo, rota, operacao, recurso alvo, resultado permitido/negado, motivo da negativa quando existir, `request_id` e timestamp. O token JWT completo, `Authorization`, `client_secret` e headers sensiveis continuam mascarados.

Capabilities opcionais por consumidor:

- `organization_override`: permite que o consumidor envie `organization` nos writes de eventos.

Capabilities nao devem substituir grants. Se HR System e External Partner tiverem os mesmos grants, devem ter o mesmo alcance operacional de lider para `POST`, update e delete em calendarios de terceiros.

Se a configuracao critica estiver ausente ou invalida, a API protegida responde com `503 INTERNAL_SECURITY_CONFIGURATION_ERROR`.

## Contrato Obrigatorio de Requisicao

```http
Authorization: Bearer <token_opaco_emitido_pelo_microservico>
```

`X-Source-System` pode ser enviado como contexto contratual auxiliar, mas nao e identidade e nao substitui a sessao local.

## Swagger Authorize e Tipos de Token

O botao **Authorize** do Swagger injeta `Authorization: Bearer ...` nas chamadas executadas pela UI. O token correto depende da rota:

- API operacional alvo (`/api/events*`, `/api/calendar-view`, `/api/sync-status`, `/api/sync*`): usar token opaco retornado por `POST /api/auth/token`.
- Admin API (`/api/admin/*`): use token opaco de sessao administrativa retornado por `POST /api/admin/auth/login` ou `POST /api/admin/auth/entra-login`. Esse token nao e JWT e o banco guarda somente `token_hash`.
- Login humano SSO admin: o frontend obtem token interativo via MSAL e envia para `POST /api/admin/auth/entra-login`; o backend emite sessao admin local. Esse token humano nao deve ser usado diretamente nas rotas operacionais.
- Microsoft Graph direto: token para `https://graph.microsoft.com`; serve para chamadas ao Graph fora deste microservico e nao autentica a API interna.

Para diagnostico seguro, use `POST /api/admin/security/jwt/inspect` ou a tela **Seguranca > Tokens**. A inspecao decodifica claims de JWT sem validar assinatura e tenta mapear consumer/admin local; ela nao substitui os middlewares reais de autenticacao.

## Como Validar Manualmente

1. Solicite sessao local em `POST /api/auth/token`.
2. Envie o token opaco em `Authorization`.

JWT Entra M2M de consumidor, token Microsoft Graph e sessao administrativa nao sao aceitos como token operacional.

## Rotacao de Credenciais

1. crie novo secret local para a integracao no painel/admin ou CLI;
2. exiba o secret uma unica vez;
3. salve apenas `client_secret_hash`;
4. atualize o backend consumidor;
5. valide `/api/auth/token` e chamadas operacionais;
6. revogue o secret antigo.

Nao reutilize a mesma credencial local entre consumidores e ambientes.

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


## Permissoes Microsoft Graph

## Objetivo

Este documento lista:

- as rotas do Microsoft Graph que o microservico usa hoje;
- as permissoes minimas que o TI precisa conceder no app registration;
- os dados que o time de infraestrutura precisa devolver para a aplicacao funcionar.

O objetivo e pedir acesso sem excesso de permissao e com rastreabilidade clara.

## Como Este Microservico Autentica No Graph

O servico usa autenticacao **app-only** com **OAuth 2.0 client credentials**.

Na pratica, isso significa:

- nao existe login interativo de usuario;
- nao usamos permissao delegada;
- o token e emitido para a aplicacao;
- o escopo solicitado em runtime e `https://graph.microsoft.com/.default`;
- as permissoes efetivas saem do conjunto de **Application permissions** concedidas no Microsoft Entra ID.

Para o TI, o pedido correto e:

- registrar ou ajustar um app no Microsoft Entra ID;
- conceder **Application permissions** no Microsoft Graph;
- aplicar **admin consent** para a organizacao.

## Permissoes Minimas Recomendadas

### Permissoes que cobrem o comportamento atual do servico

Solicitar estas permissoes de aplicativo:

| Permissao | Tipo | Necessidade no projeto | Observacao |
| --- | --- | --- | --- |
| `Calendars.ReadWrite` | Application | obrigatoria | cobre criacao, leitura, atualizacao, exclusao e sincronizacao delta de eventos |
| `MailboxSettings.ReadWrite` | Application | obrigatoria | cobre criacao e leitura da categoria `HR System` em `masterCategories` |
| `GroupMember.Read.All` | Application | obrigatoria para resolucao dinamica de equipe/setor | cobre leitura dos grupos dos quais o usuario e membro via `transitiveMemberOf`; alguns tenants podem exigir `Group.Read.All` ou `Directory.Read.All` conforme politica do Entra |

### Por que essas permissoes bastam

- `Calendars.ReadWrite` ja cobre o que seria atendido por `Calendars.Read` e `Calendars.ReadBasic`.
- `MailboxSettings.ReadWrite` ja cobre o que seria atendido por `MailboxSettings.Read`.
- Como o servico **escreve** eventos e **cria** categorias, as variantes somente leitura nao sao suficientes para o comportamento atual.
- `GroupMember.Read.All` cobre a classificacao organizacional dinamica sem precisar configurar IDs fixos de grupos no `.env`.

## Matriz De Rotas X Permissoes

### Escrita de eventos

| Uso no microservico | Metodo | Rota Graph | Permissao minima por endpoint | Permissao pedida ao TI |
| --- | --- | --- | --- | --- |
| criar evento no calendario padrao do usuario | `POST` | `/users/{userId}/events` | `Calendars.ReadWrite` | `Calendars.ReadWrite` |
| criar evento em calendario especifico | `POST` | `/users/{userId}/calendars/{calendarId}/events` | `Calendars.ReadWrite` | `Calendars.ReadWrite` |
| atualizar evento no calendario padrao | `PATCH` | `/users/{userId}/events/{eventId}` | `Calendars.ReadWrite` | `Calendars.ReadWrite` |
| atualizar evento em calendario especifico | `PATCH` | `/users/{userId}/calendars/{calendarId}/events/{eventId}` | `Calendars.ReadWrite` | `Calendars.ReadWrite` |
| excluir evento no calendario padrao | `DELETE` | `/users/{userId}/events/{eventId}` | `Calendars.ReadWrite` | `Calendars.ReadWrite` |
| excluir evento em calendario especifico | `DELETE` | `/users/{userId}/calendars/{calendarId}/events/{eventId}` | `Calendars.ReadWrite` | `Calendars.ReadWrite` |

### Leitura e sincronizacao de eventos

| Uso no microservico | Metodo | Rota Graph | Permissao minima por endpoint | Permissao pedida ao TI |
| --- | --- | --- | --- | --- |
| leitura por janela de tempo no calendario padrao | `GET` | `/users/{userId}/calendarView?startDateTime={...}&endDateTime={...}` | `Calendars.ReadBasic` ou superior | `Calendars.ReadWrite` |
| leitura por janela de tempo em calendario especifico | `GET` | `/users/{userId}/calendars/{calendarId}/calendarView?startDateTime={...}&endDateTime={...}` | `Calendars.ReadBasic` ou superior | `Calendars.ReadWrite` |
| delta sync no calendario padrao | `GET` | `/users/{userId}/calendarView/delta?startDateTime={...}&endDateTime={...}` | `Calendars.Read` ou superior | `Calendars.ReadWrite` |
| delta sync com `@odata.nextLink` ou `@odata.deltaLink` | `GET` | URL devolvida pelo Graph | `Calendars.Read` ou superior | `Calendars.ReadWrite` |

Observacao:

- quando o servico trabalha com `calendarId`, ele usa a variante do SDK para o calendario especifico;
- quando trabalha sem `calendarId`, usa o calendario padrao do usuario;
- mesmo nos fluxos de leitura, mantemos `Calendars.ReadWrite` porque o mesmo app tambem faz escrita.

### Categorias de Outlook

| Uso no microservico | Metodo | Rota Graph | Permissao minima por endpoint | Permissao pedida ao TI |
| --- | --- | --- | --- | --- |
| listar categorias existentes da mailbox | `GET` | `/users/{userId}/outlook/masterCategories` | `MailboxSettings.Read` | `MailboxSettings.ReadWrite` |
| criar categoria `HR System` quando nao existir | `POST` | `/users/{userId}/outlook/masterCategories` | `MailboxSettings.ReadWrite` | `MailboxSettings.ReadWrite` |

### Resolucao organizacional dinamica

| Uso no microservico | Metodo | Rota Graph | Permissao minima por endpoint | Permissao pedida ao TI |
| --- | --- | --- | --- | --- |
| listar grupos Entra ID de um usuario para classificar equipe/setor | `GET` | `/users/{userId}/transitiveMemberOf/microsoft.graph.group?$select=id,displayName,mail,securityEnabled` | `GroupMember.Read.All` ou permissao superior aceita pelo tenant | `GroupMember.Read.All` |

## Quando Cada Grupo De Rotas E Usado

### HR System

Quando o sistema interno cria, atualiza ou remove um evento generico com `source_system=hr_system`, o microservico:

1. garante a categoria `HR System` na mailbox do colaborador;
2. publica o evento no Graph;
3. atualiza ou remove esse evento conforme o ciclo de vida interno.

Por isso, o fluxo de HR System depende de:

- `MailboxSettings.ReadWrite`
- `Calendars.ReadWrite`

### Sync administrativo

Quando o servico executa sincronizacao full ou incremental de uma conta, ele consulta:

- `calendarView`
- `calendarView/delta`
- `transitiveMemberOf/microsoft.graph.group` para atualizar o snapshot organizacional da conta, sem lookup Graph nas rotas de leitura

Por isso, o fluxo de sync depende de:

- `Calendars.ReadWrite`
- `GroupMember.Read.All`

## Pedido Objetivo Para O TI

Voce pode enviar algo proximo disto:

```text
Precisamos de um app registration no Microsoft Entra ID para integracao server-to-server com Microsoft Graph.

Tipo de autenticacao:
- OAuth 2.0 client credentials
- sem login interativo
- sem delegated permissions

Microsoft Graph - Application permissions necessarias:
- Calendars.ReadWrite
- MailboxSettings.ReadWrite
- GroupMember.Read.All

Necessario aplicar admin consent para o tenant.

O app sera usado para:
- criar, atualizar e excluir eventos em calendarios de usuarios;
- consultar calendarView e calendarView/delta para sincronizacao;
- listar/criar categorias Outlook em masterCategories, especialmente a categoria "HR System".
- consultar os grupos Entra ID de cada usuario sincronizado para resolver equipe e setor dinamicamente.
```

## Dados Que O TI Precisa Entregar Para A Aplicacao

Depois do cadastro e consentimento, o time precisa receber:

- `tenant_id`
- `client_id`
- `client_secret`
- confirmacao de que o consentimento administrativo foi aplicado

Esses valores preenchem:

- `MICROSOFT_GRAPH_TENANT_ID`
- `MICROSOFT_GRAPH_CLIENT_ID`
- `MICROSOFT_GRAPH_CLIENT_SECRET`
- `MICROSOFT_GRAPH_SCOPE=https://graph.microsoft.com/.default`

## Recomendacao De Seguranca Para O TI

As permissoes `Calendars.ReadWrite` e `MailboxSettings.ReadWrite` em modo application podem atingir mailboxes do tenant inteiro.

Se a politica da empresa exigir escopo reduzido, vale pedir ao TI para avaliar:

- limitar o app a um conjunto especifico de mailboxes;
- aplicar **Application Access Policy** quando a governanca do tenant exigir restricao por grupo ou conjunto de caixas.

Observacao importante:

- esta recomendacao e baseada na documentacao oficial da propria Microsoft para `Calendars.ReadWrite`, `MailboxSettings.Read` e `MailboxSettings.ReadWrite`, que informam a possibilidade de restricao por application access policy.

## O Que Nao Precisa Pedir Neste Momento

Hoje o microservico **nao** precisa destas permissoes para o comportamento implementado:

- `User.Read`
- `User.Read.All`
- `Mail.Read`
- `Mail.ReadWrite`
- `Files.Read.All`
- permissoes delegadas

Tambem nao ha uso atual de:

- webhooks/subscriptions do Graph;
- Teams APIs;
- contatos;
- SharePoint.

Ha uso de grupos do Entra ID apenas para resolucao organizacional dinamica por usuario. Esse uso deve ser concedido como **Application permission**; permissao delegada `GroupMember.Read.All` nao atende este microservico porque o fluxo usa client credentials.

## Fontes Oficiais

- Create event: https://learn.microsoft.com/en-us/graph/api/user-post-events?view=graph-rest-1.0
- Update event: https://learn.microsoft.com/en-us/graph/api/event-update?view=graph-rest-1.0
- Delete event: https://learn.microsoft.com/en-us/graph/api/event-delete?view=graph-rest-1.0
- List calendarView: https://learn.microsoft.com/en-us/graph/api/user-list-calendarview?view=graph-rest-1.0
- Delta query para eventos em calendar view: https://learn.microsoft.com/en-us/graph/api/event-delta?view=graph-rest-1.0
- List masterCategories: https://learn.microsoft.com/en-us/graph/api/outlookuser-list-mastercategories?view=graph-rest-1.0
- Create Outlook category: https://learn.microsoft.com/en-us/graph/api/outlookuser-post-mastercategories?view=graph-rest-1.0
- List user transitive memberOf: https://learn.microsoft.com/en-us/graph/api/user-list-transitivememberof?view=graph-rest-1.0
- Permissions reference: https://learn.microsoft.com/en-us/graph/permissions-reference?view=graph-rest-1.0

## Observacoes De Implementacao

As rotas listadas acima foram cruzadas com o codigo atual do projeto, principalmente:

- `app/Integrations/MicrosoftGraph/Clients/MicrosoftGraphCalendarClient.php`
- `app/Integrations/MicrosoftGraph/Clients/MicrosoftGraphUserGroupClient.php`
- `app/Integrations/MicrosoftGraph/Auth/MicrosoftGraphClientCredentialsProvider.php`
- `config/services.php`

Inferencia explicita:

- a exigencia de **Application permissions** decorre do uso de client credentials com escopo `.default`;
- a necessidade pratica de pedir `Calendars.ReadWrite` e `MailboxSettings.ReadWrite` decorre do conjunto completo de operacoes realmente implementadas pelo microservico, nao apenas de um endpoint isolado.
