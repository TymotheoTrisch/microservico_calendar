# Seguranca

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

O teste administrativo de token operacional deve estar bloqueado em producao:

```env
ADMIN_OPERATIONAL_TOKEN_TEST_ENABLED=false
ADMIN_OPERATIONAL_TOKEN_TEST_BLOCKED_ENVIRONMENTS=production
```

Esse endpoint existe para suporte interno controlado, exige permissao administrativa e nao deve substituir o fluxo real do sistema integrador.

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
- `ADMIN_OPERATIONAL_TOKEN_TEST_ENABLED=false`.
- `ADMIN_OPERATIONAL_TOKEN_TEST_BLOCKED_ENVIRONMENTS=production`.
- TLS/proxy configurado.
- Backup e restore testados.
- Workers e scheduler ativos.
- `queue:restart` apos deploy.
- OpenAPI validado.
- Logs sem secrets.
