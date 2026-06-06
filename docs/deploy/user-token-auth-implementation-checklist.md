# Checklist: autenticacao local de integracao confiavel

> Gate antes dos commits finais: concluir `docs/planning/operational-auth-hardening-checklist.md`.

## Fase 0 - Diagnostico

- [x] Mapear rotas operacionais atuais.
- [x] Mapear middlewares atuais.
- [x] Mapear uso de `AuthenticatedConsumer`.
- [x] Mapear `ConsumerAuthorizationService`.
- [x] Mapear `api_consumers`, scopes, operations e grants.
- [x] Mapear `MicrosoftEntraJwtValidator` e `EntraJwtConsumerResolver`.
- [x] Mapear padrao de sessao opaca em `admin_sessions`.
- [x] Confirmar que health continua publico.
- [x] Confirmar que painel admin e separado.

## Fase 1 - Configuracao base

- [x] Criar `config/app_auth.php`.
- [x] Adicionar `APP_AUTH_ENABLED=true`.
- [x] Adicionar `APP_AUTH_DRIVER=local_session`.
- [x] Adicionar `APP_AUTH_SESSION_TTL_MINUTES=480`.
- [x] Adicionar `APP_AUTH_REFRESH_GRACE_MINUTES=15`.
- [x] Remover a flag transicional de M2M operacional.
- [x] Adicionar `APP_AUTH_SERVICE_SECRET_PEPPER`.
- [x] Adicionar `APP_AUTH_TOKEN_BYTES=48`.
- [ ] Adicionar rate limits especificos para login de servico.

## Fase 2 - Banco de dados

- [x] Criar `api_consumer_credentials`.
- [x] Criar `auth_sessions`.
- [ ] Permitir `api_consumers.entra_app_id` nullable ou deprecado para fluxo local em migration futura.
- [x] Indexar `credential_id`.
- [x] Indexar `token_hash`.
- [x] Indexar `api_consumer_id`, `calendar_account_id`, `expires_at`, `revoked_at`, `source_system`.
- [x] Salvar apenas `secret_hash`.
- [x] Salvar apenas `token_hash`.

## Fase 3 - Servicos e DTOs

- [x] Criar `OperationalActor`.
- [x] Criar `AuthSession`.
- [x] Criar `ServiceCredentialPlaintext`.
- [x] Criar `ServiceCredentialHasher`.
- [x] Criar `AuthTokenGenerator`.
- [x] Criar `AuthSessionTokenService`.
- [x] Criar `OperationalPermissionResolver`.
- [x] Consolidar `OperationalActor` com `consumer_id`, `owner_email` e `operations`.
- [x] Criar adapter transicional `OperationalActorToAuthenticatedConsumerAdapter`.
- [x] Criar resolver local por `credential_id + client_secret`.
- [ ] Adaptar ou embrulhar `ConsumerRegistry` para resolver por `consumer_id`.
- [ ] Generalizar autorizacao por recurso sem depender semanticamente de Entra.

## Fase 3.1 - Comandos Artisan de credenciais locais

- [x] `auth:service-credentials:create {consumer_id}`.
- [x] `auth:service-credentials:list {consumer_id?}`.
- [x] `auth:service-credentials:revoke {credential_id}`.
- [x] `auth:sessions:list`.
- [x] Manter `consumers:list`.
- [x] Manter `consumers:show` e exibir contagem de credenciais locais ativas.
- [x] Manter `consumers:sync-from-config`.
- [x] Nao exibir secrets em listagens.

## Fase 4 - Rotas de auth operacional

- [x] `POST /api/auth/service-login`.
- [x] `POST /api/auth/token` com `grant_type=trusted_application`.
- [x] `POST /api/auth/token` com `grant_type=trusted_application_user`.
- [x] Manter `POST /api/auth/service-login` como alias legado/deprecated.
- [x] `POST /api/auth/refresh`.
- [x] `POST /api/auth/logout`.
- [x] `GET /api/auth/me`.
- [ ] Planejar `POST /api/auth/entra-login` como futuro/opcional.
- [ ] Garantir que `/api/admin/auth/*` continue separado.

## Fase 5 - Middlewares

- [x] Criar `app.auth` para rotas de sessao local.
- [x] Criar `operational.auth` para modo dual nas rotas de leitura.
- [ ] Criar `app.source`.
- [ ] Criar `app.permission`.
- [ ] Criar `app.operation`.
- [x] Adaptar auditoria das rotas migradas com `auth_mode` e `subject_type`.
- [ ] Criar ou adaptar rate limit por `consumer_id`.
- [x] Registrar aliases em `bootstrap/app.php`.

## Fase 6 - Integracoes operacionais e lideres

- [ ] Cadastrar integracao `home_office`.
- [ ] Cadastrar integracao `calendar_global`.
- [ ] Gerar `client_id`.
- [ ] Gerar `client_secret` e exibir uma unica vez.
- [ ] Configurar scopes `events.read`, `events.write`.
- [ ] Configurar operations `events.create`, `events.read`, `events.update`, `events.delete`.
- [ ] Configurar grants conforme escopo real dos lideres/operadores, sem diferenciar permissao por `source_system`.
- [ ] Documentar campos de auditoria `actor_email`, `leader_email`, `source_request_id`, `schedule_id`.
- [ ] Garantir que funcionarios alvo nao precisem login.
- [ ] Garantir que Home Office e Calendar Global possam ter permissoes equivalentes de `POST`, update e delete em calendarios de terceiros.

## Fase 7 - Migracao das rotas

- [x] Remover `internal.auth` e o fallback M2M das rotas operacionais.
- [x] Aceitar token local novo em modo dual para rotas de leitura.
- [x] Testar rotas de leitura com token local.
- [ ] Atualizar consumidores.
- [x] Validar rotas operacionais somente com token local.
- [x] Remover obrigatoriedade de Entra M2M em runtime operacional.
- [ ] Limpar scripts/docs M2M depois de homologado.

## Fase 8 - Testes minimos

- [x] Criar credencial para consumer existente.
- [x] Rejeitar consumer inexistente.
- [x] Rejeitar consumer desabilitado.
- [x] Secret nao e salvo em texto puro.
- [x] Hash valida secret correto.
- [x] Hash rejeita secret errado.
- [x] Listagem nao exibe secret.
- [x] Revogar credencial.
- [x] Credencial revogada nao conta como ativa.
- [x] Sessao salva apenas `token_hash`.
- [x] Sessao expirada e detectavel.
- [x] Comandos existentes de consumers continuam funcionando.
- [x] `service-login` valido cria sessao.
- [x] `service-login` invalido retorna `401`.
- [x] `service-login` com consumer desabilitado retorna `403`.
- [x] `service-login` com source_system divergente retorna `403`.
- [x] `service-login` atualiza `last_used_at`.
- [x] `service-login` audita sucesso.
- [x] `service-login` audita falha sem secret.
- [x] Token local valido acessa rota operacional migrada.
- [x] Token expirado retorna `401` em rota operacional migrada.
- [x] Token revogado retorna `401` em rota operacional migrada.
- [x] `GET /api/auth/me` com token valido retorna sessao.
- [x] `GET /api/auth/me` sem token retorna `401`.
- [x] `GET /api/auth/me` com token invalido retorna `401`.
- [x] Token expirado retorna `401` em rota de sessao local.
- [x] Token revogado retorna `401` em rota de sessao local.
- [x] Refresh rotaciona sessao.
- [x] Logout revoga sessao.
- [x] Token antigo deixa de funcionar apos refresh.
- [x] Novo token funciona em `GET /api/auth/me`.
- [x] Refresh com consumer desabilitado retorna `403`.
- [x] Auditoria de sessao nao contem token bruto nem `token_hash`.
- [x] `trusted_application_user` valido valida usuario Entra e cria sessao `calendar_account`.
- [x] `trusted_application_user` com token invalido/expirado/audience/tenant invalido retorna `401`.
- [x] `trusted_application_user` sem `calendar_account`, sem perfil ou com conta desabilitada retorna `403`.
- [x] `trusted_application_user` nao expÃµe token Microsoft, client secret ou hashes em resposta/auditoria.
- [x] Home Office e Calendar Global retornam mesmas permissoes quando usam o mesmo perfil do usuario.
- [x] Home Office cria evento para funcionario sem login do funcionario quando perfil permite.
- [x] Home Office atualiza evento de funcionario quando perfil permite.
- [x] Home Office deleta evento de funcionario quando perfil permite.
- [x] Calendar Global usa o mesmo modelo de permissao funcional para escrita principal.
- [x] Respond/cancel/forward aceitam token local humano quando perfil, operacao e regra Graph permitem.
- [x] Respond/cancel/forward validam participacao e escopo antes de criar job.
- [x] Respond/cancel/forward mantem job Graph com origem funcional `calendar_global` e auditoria do chamador.
- [x] Telemetry operacional aceita token local humano quando perfil, operacao e escopo permitem.
- [x] Telemetry operacional retorna `404` para evento fora de escopo.
- [x] Telemetry operacional mantem sanitizacao de payloads e metadados diagnosticos.
- [x] Telemetry operacional audita contexto do ator e alvo sem tokens/secrets/hashes.
- [x] Sync administrativo aceita token local humano quando perfil, operacao e escopo permitem.
- [x] Sync administrativo bloqueia token local invalido/expirado/revogado sem fallback legado.
- [x] Sync administrativo mantem Entra M2M legado apenas quando ``.
- [x] Token local cobre leitura, escrita, acao Graph, telemetry e sync admin.
- [x] JWT Entra M2M de consumidor e rejeitado como token de sessao invalido.
- [x] Admin continua separado.
- [x] Sync administrativo audita contexto do ator e alvo sem tokens/secrets/hashes.
- [x] Escrita principal nao usa igualdade de `source_system` como fronteira primaria.
- [x] `trusted_application` local tecnico e bloqueado para escrita e acoes por padrao; telemetry exige grant tecnico explicito.
- [x] `source_system` divergente retorna `403`.
- [x] Operacao nao permitida retorna `403` em leitura migrada.
- [x] Target fora de escopo retorna `403`.
- [x] `X-Source-System` nao amplia permissao.
- [x] Health continua publico.
- [x] Admin continua separado.
- [x] Suite completa passa.

## Fase 9 - Documentacao pos-implementacao

- [x] Atualizar `docs/deploy/openapi.yaml` com `/api/auth/service-login`.
- [x] Atualizar exemplos reais em `docs/deploy/api-guide.md`.
- [x] Atualizar exemplos reais em `docs/deploy/consumer-home-office.md`.
- [ ] Atualizar runbooks de producao Home Office.
- [ ] Atualizar telas/admin docs se a gestao de credenciais entrar no painel.

## Riscos

- [ ] Reaproveitar `api_consumers` exige migration cuidadosa por causa de `entra_app_id` unique.
- [ ] Modo dual pode mascarar cliente ainda usando M2M; auditar uso por `auth_mode`.
- [ ] Secrets locais precisam de politica clara de exibicao unica e rotacao.
- [ ] Auditoria de ator Home Office nao pode ser confundida com autenticacao.
- [ ] Sync admin deve continuar restrito por permissao/grant explicito, nao por nome da aplicacao.
