# Checklist de implementacao: token proprio por usuario

> Status: substituido pelo checklist atual em `docs/deploy/user-token-auth-implementation-checklist.md`.
> Este arquivo foi mantido apenas como historico do rascunho anterior. A decisao atual prioriza credenciais locais de integracao confiavel e token opaco operacional do microservico.
> Atualizacao de decisao: Home Office e Calendar Global devem poder receber os mesmos grants para criar, atualizar e deletar eventos em calendarios de terceiros; nao diferenciar permissao por `source_system`.

## Principios

- Simples: comecar com sessao opaca em banco.
- Seguro: Microsoft valida identidade; o microservico valida permissao.
- Reversivel: manter modo legado temporario ate a migracao estar testada.
- Sem token bruto persistido: salvar apenas hash.
- Sem confiar em header de origem como identidade.

## 1. Preparacao

- [ ] Confirmar quais clientes chamam o microservico: backend Home Office, backend Calendar Global, painel admin ou outros.
- [ ] Confirmar qual aplicacao faz o login Microsoft interativo de cada usuario.
- [ ] Definir se `source_system` sera unico por usuario/sessao ou se uma sessao podera operar em mais de uma origem.
- [ ] Definir TTL inicial da sessao local.
- [ ] Definir janela de refresh.
- [ ] Definir quais rotas de sync exigem perfil global ou `sync_operator`.

## 2. Configuracao

Adicionar variaveis novas:

```env
APP_AUTH_ENABLED=true
APP_AUTH_DRIVER=local_session
APP_AUTH_SESSION_TTL_MINUTES=480
APP_AUTH_REFRESH_GRACE_MINUTES=15

APP_ENTRA_TENANT_ID=
APP_ENTRA_CLIENT_ID=


```

Observacao: os nomes podem ser ajustados para evitar conflito com `ADMIN_*` e `ENTRA_*` atuais.

## 3. Banco de dados

- [ ] Criar migration para `auth_sessions`.
- [ ] Indexar `token_hash`.
- [ ] Indexar `calendar_account_id`.
- [ ] Indexar `expires_at` e `revoked_at`.
- [ ] Registrar `source_system`, `auth_mode`, IP e user agent.
- [ ] Avaliar se `calendar_accounts` precisa de campos adicionais para perfis operacionais.

## 4. DTOs e servicos

Criar ou generalizar:

- [ ] `Application\Auth\DTOs\AppActor`.
- [ ] `Application\Auth\DTOs\AppSession`.
- [ ] `Application\Auth\Actions\AppAuthTokenService`.
- [ ] `Infrastructure\Security\AppEntraJwtValidator`.
- [ ] `Application\Auth\Services\AppPermissionResolver`.
- [ ] `Application\Auth\Services\AppSessionGuard`.

Reaproveitar como referencia:

- `AdminEntraJwtValidator`
- `AdminAuthTokenService`
- `AdminCalendarAccessService`

Evitar acoplar rotas operacionais a classes com semantica exclusiva de admin.

## 5. Rotas de autenticacao

Implementar:

- [ ] `POST /api/auth/entra-login`
- [ ] `POST /api/auth/refresh`
- [ ] `POST /api/auth/logout`
- [ ] `GET /api/auth/me`

Payload sugerido para login:

```json
{
  "access_token": "<token_humano_entra>",
  "source_system": "calendar_global"
}
```

Resposta sugerida:

```json
{
  "data": {
    "token": "<token_opaco_do_microservico>",
    "expires_at": "2026-06-03T22:00:00Z",
    "user": {
      "id": "<calendar_account_id>",
      "email": "usuario@empresa.com",
      "name": "Usuario",
      "source_system": "calendar_global",
      "permissions": ["events.read", "events.write"],
      "calendar_access_profile": "own_write"
    }
  }
}
```

## 6. Middlewares

Implementar:

- [ ] `AuthenticateAppRequest`
- [ ] `AuthorizeAppSource`
- [ ] `AuthorizeAppPermission`
- [ ] `AuthorizeAppOperation`
- [ ] Registrar aliases em `bootstrap/app.php` ou provider equivalente.

Comportamentos obrigatorios:

- [ ] Sem `Authorization` retorna `401`.
- [ ] Token malformado retorna `401`.
- [ ] Token revogado retorna `401`.
- [ ] Token expirado retorna `401`.
- [ ] Sessao de conta desativada retorna `401` ou `403`, conforme padrao definido.
- [ ] Header `X-Source-System` divergente retorna `403`.

## 7. Autorizacao por recurso

Adaptar a camada atual de autorizacao de consumer para ator humano:

- [ ] Criacao valida se usuario pode criar evento para `owner_email`.
- [ ] Listagem aplica escopo automaticamente.
- [ ] Filtros de query string apenas restringem, nunca ampliam.
- [ ] Detalhe retorna `404` para evento fora do escopo.
- [ ] Patch bloqueia antes de alterar banco.
- [ ] Delete bloqueia antes de criar job.
- [x] Respond/cancel/forward validam participacao e escopo.
- [x] Respond/cancel/forward aceitam token local humano quando perfil, operacao e regra Graph permitem.
- [x] Respond/cancel/forward mantem job Graph com origem funcional `calendar_global` e auditoria do chamador.
- [x] Telemetry operacional valida escopo e sanitizacao.
- [x] Sync-status respeita escopo.
- [ ] Rotas de sync admin exigem permissao explicita.

## 8. Migracao de rotas

Ordem sugerida:

- [ ] Adicionar novas rotas `/api/auth/*`.
- [x] Adicionar `app.auth` e `operational.auth`, removendo `internal.auth` operacional.
- [ ] Criar testes novos usando token local.
- [ ] Colocar rotas operacionais em modo dual temporario.
- [ ] Atualizar documentacao de consumo.
- [ ] Migrar clientes.
- [ ] Desabilitar legado com ``.
- [ ] Remover scripts/documentos M2M somente depois de validacao em ambiente real.

## 9. Testes minimos

Criar suite nova:

- [ ] `AppAuthLoginTest`
- [ ] `AppSessionAuthenticationTest`
- [ ] `AppResourceAuthorizationTest`
- [ ] `OperationalRoutesWithUserTokenTest`

Cenarios:

- [ ] Login Entra valido cria sessao.
- [ ] Login Entra invalido retorna `401`.
- [ ] Usuario sem conta ativa retorna `403`.
- [ ] Usuario com propria conta lista apenas seus eventos.
- [ ] Usuario de equipe lista apenas equipe.
- [ ] Usuario global lista todos os eventos permitidos.
- [ ] POST cria apenas para owner permitido.
- [ ] PATCH fora do escopo nao muda banco.
- [ ] DELETE fora do escopo nao cria job.
- [ ] `X-Source-System` divergente nao amplia permissao.
- [ ] Refresh troca token e invalida o anterior.
- [ ] Logout revoga token.
- [ ] Health segue publico.

## 10. Documentacao a atualizar depois da implementacao

- [ ] `docs/deploy/authentication.md`
- [ ] `docs/deploy/security.md`
- [ ] `docs/deploy/api-guide.md`
- [ ] `docs/deploy/openapi.yaml`
- [ ] `docs/deploy/local-development.md`
- [ ] `docs/deploy/consumer-home-office.md`
- [ ] `docs/deploy/consumer-calendar-global.md`
- [ ] `docs/admin-panel.md`, se o painel tambem passar a usar `/api/auth/*`.

## 11. Riscos e decisoes pendentes

- [ ] Decidir se login humano sera feito pelo frontend ou pelo backend da aplicacao consumidora.
- [ ] Decidir se o microservico precisa aceitar authorization code ou apenas access token ja obtido.
- [ ] Decidir se o token local deve ser opaco em banco ou JWT proprio em fase futura.
- [ ] Decidir como representar usuario tecnico sem pessoa humana, caso algum job precise chamar a API.
- [ ] Definir politica de expiracao curta para ambientes externos.
- [ ] Definir estrategia de auditoria para correlacionar usuario humano, sistema origem e request id.
