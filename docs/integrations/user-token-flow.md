# Integracao de sistemas terceiros com autenticacao operacional

Este documento descreve como Home Office, Calendar Global e outros sistemas terceiros devem autenticar usuarios no microservico para executar requests operacionais. Esse fluxo e separado do login do painel administrativo.

## Resumo da arquitetura

Existem duas identidades diferentes em uma chamada:

- **aplicacao consumidora**: Home Office ou Calendar Global, identificada por `credential_id`, `client_secret` e `source_system`;
- **usuario humano**: identificado por um token Microsoft Entra valido enviado em `user_assertion`.

O token Microsoft Entra e usado apenas como prova temporaria da identidade humana durante a criacao da sessao operacional. Depois da troca, a aplicacao usa somente o token opaco emitido pelo microservico.

```text
Usuario
  |
  | login Microsoft Entra
  v
Aplicacao externa
  |
  | credential_id + client_secret + token Entra do usuario
  v
POST /api/auth/token
  |
  | token opaco do microservico
  v
Requests operacionais com Authorization: Bearer <token_opaco>
```

## Diferenca entre os grants

### `trusted_application_user`

Representa uma acao executada por uma aplicacao confiavel em nome de um usuario humano.

O microservico valida:

1. a credencial local da aplicacao;
2. assinatura, tenant, issuer, audience e validade do token Entra;
3. `oid`, `tid` e email do usuario;
4. a existencia e o estado da `calendar_account`;
5. o `calendar_access_profile_id` do usuario.

As permissoes resultantes pertencem ao usuario autenticado e ao perfil configurado para ele. Esse e o grant correto para leitura, escrita, acoes de calendario e sync iniciados por lider ou operador.

Os seguintes dados da aplicacao permanecem fixos ate rotacao ou revogacao:

```text
credential_id
client_secret
source_system
```

O `user_assertion.token` muda conforme o login ou renovacao Microsoft do usuario. A mesma credencial da aplicacao pode ser usada para varios usuarios, mas cada usuario deve fornecer sua propria assercao Entra e receber sua propria sessao opaca do microservico.

Nao compartilhe um token opaco `trusted_application_user` entre usuarios.

### `trusted_application`

Representa somente a aplicacao tecnica, sem identidade humana.

O microservico valida:

```text
credential_id
client_secret
source_system
```

Nao existe `user_assertion`. As permissoes vem exclusivamente dos grants tecnicos do consumer.

Esse grant deve ser restrito a operacoes realmente automaticas e sem usuario presente, como leitura tecnica, health, telemetry ou processamento agendado explicitamente autorizado. No modelo atual, escrita, acoes Graph e sync administrativo ficam bloqueados por padrao para esse grant.

Nao use `trusted_application` para contornar a autorizacao de um usuario humano.

## Quando emitir uma sessao operacional

A aplicacao externa nao precisa chamar `/api/auth/token` a cada request.

Fluxo recomendado:

1. O usuario entra na aplicacao externa pelo Microsoft Entra.
2. A aplicacao externa mantem a sessao do usuario e o cache Microsoft usando MSAL ou Microsoft.Identity.Web.
3. Somente quando o usuario executar uma funcionalidade que usa o microservico, o backend consumidor verifica se ja possui um token opaco operacional valido para aquele usuario.
4. Se existir token opaco valido, reutiliza-o.
5. Se o token estiver perto de expirar e ainda estiver dentro de `refresh_expires_at`, chama `POST /api/auth/refresh` e substitui o token antigo.
6. Se nao houver sessao operacional valida ou renovavel, ou se `absolute_expires_at` tiver sido atingido, adquire silenciosamente uma assercao Entra atual do usuario e chama `POST /api/auth/token` com `trusted_application_user`.
7. Se a aquisicao silenciosa exigir interacao, solicita novo login ou consentimento Microsoft ao usuario.

Portanto, o token Entra nao deve ser guardado indefinidamente para ser reutilizado em todos os logins do microservico. Ele expira e pode deixar de representar as politicas atuais do tenant. Use a biblioteca Microsoft para cache e renovacao, e obtenha uma assercao valida quando precisar criar uma nova sessao operacional.

## Como o token Entra retorna no login Microsoft

Use o fluxo **Authorization Code com OpenID Connect e PKCE**, implementado por uma biblioteca Microsoft:

- SPA: `@azure/msal-browser`;
- backend .NET: `Microsoft.Identity.Web` ou MSAL.NET;
- outras plataformas: biblioteca MSAL correspondente.

Fluxo simplificado:

1. A aplicacao redireciona o navegador para `/authorize`.
2. O usuario autentica no Microsoft Entra.
3. O Entra redireciona para a `redirect_uri` cadastrada, enviando um `code` curto e de uso unico.
4. A biblioteca troca o `code` no endpoint `/token`.
5. O resultado da biblioteca contem a conta autenticada, expiracao e tokens aplicaveis, incluindo o `id_token` quando OpenID Connect foi solicitado.

Nao implemente manualmente a chamada ao `/authorize` nem a troca do authorization code quando uma biblioteca MSAL estiver disponivel.

O `id_token` identifica o usuario para a aplicacao cliente. Sua claim `aud` normalmente e o Application (client) ID do App Registration que realizou o login. Para o microservico aceitar esse token como `user_assertion`, essa audience deve estar em `APP_AUTH_ENTRA_ALLOWED_AUDIENCES`.

O microservico atual aceita:

```json
{
  "provider": "microsoft_entra",
  "token_type": "id_token",
  "token": "__ID_TOKEN_VALIDO_DO_USUARIO__"
}
```

Ele tambem aceita `token_type=access_token`, desde que o token possua as claims humanas exigidas e sua audience esteja permitida. Para uma integracao mais formal, o TI pode expor uma API/scope delegado destinado ao microservico e emitir um access token para essa audience. No estado atual, o `id_token` do App Registration permitido e suficiente para a troca.

## Fluxo para SPA com backend proprio

Esse e o desenho recomendado quando Home Office ou Calendar Global possuem frontend SPA e backend:

```text
SPA                         Backend consumidor              Microservico
 |                                  |                            |
 | login MSAL com PKCE              |                            |
 |<--- resultado do login ----------|                            |
 |                                  |                            |
 | request funcional + contexto ---->|                            |
 |                                  | adquire/recebe assercao     |
 |                                  | Entra valida do usuario     |
 |                                  |                            |
 |                                  | POST /api/auth/token ------>|
 |                                  | credential_id + secret      |
 |                                  | + user_assertion            |
 |                                  |<----- token opaco ----------|
 |                                  |                            |
 |                                  | request operacional ------->|
 |                                  | Authorization: Bearer opaco |
```

Regras:

- o `client_secret` local da integracao existe somente no backend consumidor;
- o navegador nunca chama `/api/auth/token` com o `client_secret`;
- o backend guarda o token opaco por usuario/sessao;
- o token Entra bruto nao deve ser salvo em logs, banco funcional ou payload de auditoria;
- a SPA deve deixar o MSAL administrar o cache Microsoft;
- quando necessario, a SPA pode enviar uma assercao Entra valida ao seu proprio backend por HTTPS, que imediatamente realiza a troca e descarta a assercao bruta.

## Fluxo para aplicacao web com login no backend

Quando o login Microsoft e concluido no backend da aplicacao consumidora:

1. Use Authorization Code flow com um confidential client.
2. Deixe Microsoft.Identity.Web ou MSAL administrar o token cache.
3. Relacione o cache a sessao ou ao usuario autenticado.
4. No primeiro uso do microservico, tente adquirir silenciosamente um token atual.
5. Chame `/api/auth/token` no backend, adicionando a credencial local da integracao.
6. Guarde somente a sessao operacional opaca necessaria para os requests seguintes.

O token cache Microsoft deve ser protegido e, quando persistido ou distribuido, criptografado e isolado por usuario/sessao. Nao armazene tokens Microsoft em texto puro.

## Request de login humano no microservico

```http
POST /api/auth/token
Content-Type: application/json
Accept: application/json
```

```json
{
  "grant_type": "trusted_application_user",
  "credential_id": "home_office-xxxxxxxxxxxxxxxx",
  "client_secret": "__SECRET_LOCAL_DA_INTEGRACAO__",
  "source_system": "home_office",
  "user_assertion": {
    "provider": "microsoft_entra",
    "token_type": "id_token",
    "token": "__ID_TOKEN_VALIDO_DO_USUARIO__"
  },
  "context": {
    "request_origin": "calendar_operation"
  }
}
```

A resposta contem um token opaco do microservico:

```json
{
  "success": true,
  "data": {
    "token": "__TOKEN_OPACO_DO_MICROSSERVICO__",
    "token_type": "Bearer",
    "expires_at": "2026-06-06T12:00:00Z",
    "refresh_expires_at": "2026-06-06T12:15:00Z",
    "auth_mode": "trusted_application_user",
    "user": {
      "email": "usuario@empresa.com",
      "calendar_access_profile": "own_write_team_sector_write"
    }
  }
}
```

Use o token opaco nas chamadas seguintes:

```http
Authorization: Bearer __TOKEN_OPACO_DO_MICROSSERVICO__
X-Source-System: home_office
```

## Armazenamento recomendado

### Credencial fixa da aplicacao

Guardar no backend consumidor em secret manager, cofre de segredos ou variavel protegida:

- `credential_id`;
- `client_secret`;
- `source_system`.

O `client_secret` deve ter rotacao, nunca deve ir ao navegador e nunca deve aparecer em logs.

### Token Microsoft Entra do usuario

- Preferir o token cache da biblioteca MSAL.
- Adquirir silenciosamente uma assercao atual quando uma nova sessao operacional precisar ser criada.
- Nao guardar o token bruto em banco funcional, logs ou auditoria.
- Nao reutilizar token expirado.
- Nao tratar o `id_token` como token permanente de sessao da aplicacao.

### Token opaco do microservico

- Guardar server-side, associado ao usuario e ao consumer.
- Guardar `expires_at` e `refresh_expires_at`.
- Guardar `absolute_expires_at` e `session_chain_id`.
- Reutilizar enquanto valido.
- Substituir atomicamente depois de `/api/auth/refresh`, pois o token anterior e revogado.
- Ao receber `APP_SESSION_ABSOLUTE_EXPIRED`, obter nova assercao Entra e realizar novo login operacional.
- Ao receber `429`, respeitar o header `Retry-After`.
- Revogar com `/api/auth/logout` quando a sessao funcional terminar.
- Nao compartilhar entre usuarios.

Uma chave de cache adequada seria semelhante a:

```text
operational_session:{consumer_id}:{entra_tenant_id}:{entra_object_id}
```

O valor deve ser criptografado ou protegido pelo mecanismo de secrets/sessao do backend.

## Configuracao necessaria no App Registration

Validar com o TI:

- tenant igual ao `APP_AUTH_ENTRA_TENANT_ID`;
- App Registration apropriado para o tipo de aplicacao;
- redirect URIs exatas de desenvolvimento e producao;
- Authorization Code flow com PKCE para SPA;
- scopes OIDC `openid`, `profile` e `email`;
- usuarios atribuidos ao Enterprise Application, se a politica exigir;
- claim de email utilizavel: `preferred_username`, `email` ou `upn`;
- Application (client) ID ou audience da API incluido em `APP_AUTH_ENTRA_ALLOWED_AUDIENCES`;
- politica de Conditional Access e MFA compativel com o fluxo interativo e a aquisicao silenciosa.

O App Registration usado para login humano nao precisa de `client_credentials` para esse fluxo. `client_credentials` representa somente a aplicacao e nao retorna identidade humana.

## Restricoes e decisoes de seguranca

- `trusted_application_user` e o padrao para acoes iniciadas por usuario.
- `trusted_application` deve permanecer restrito a automacoes explicitamente autorizadas.
- A aplicacao pode reutilizar sua credencial fixa, mas deve usar uma assercao Entra valida do usuario ao criar uma nova sessao humana.
- Depois da troca, reutilize o token opaco do microservico; nao envie o token Entra em cada request operacional.
- `source_system` e contexto e auditoria; ele nao concede permissao.
- Nunca aceite email, `actor_email` ou identificador enviado no payload como prova de identidade.
- Nunca exponha o `client_secret` local no frontend.

## Referencias Microsoft

- Authorization Code flow com OpenID Connect e PKCE: https://learn.microsoft.com/en-us/entra/identity-platform/v2-oauth2-auth-code-flow
- Claims do ID token e audience: https://learn.microsoft.com/en-us/entra/identity-platform/id-token-claims-reference
- Aquisicao e cache de tokens com MSAL: https://learn.microsoft.com/en-us/entra/identity-platform/msal-acquire-cache-tokens
