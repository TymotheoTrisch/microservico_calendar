# Integracao Com O Sistema De Home Office

## Papel do consumidor

O `home_office` usa este microservico no modo transacional.

Responsabilidades principais:

- identificar o colaborador por `owner_email`
- criar eventos `home_office`
- atualizar eventos existentes quando a escala mudar
- remover eventos cancelados
- consultar leitura local quando precisar confirmar o estado persistido

O `home_office` nao deve administrar sync de Graph por endpoints operacionais.

## Autenticacao e scopes

Consumidor esperado:

- `home_office`

Scopes minimos:

- `events.read`
- `events.write`

Direcao alvo:

1. O backend Home Office autentica em `POST /api/auth/token` usando credencial local do microservico.
2. O microservico retorna token opaco.
3. O Home Office usa `Authorization: Bearer <token_do_microservico>` nas chamadas operacionais.

Criar credencial local:

```bash
php artisan auth:service-credentials:create home_office --json
```

Login:

```json
{
  "grant_type": "trusted_application",
  "credential_id": "home_office-xxxxxxxxxxxxxxxx",
  "client_secret": "__SECRET_EXIBIDO_APENAS_NA_CRIACAO__",
  "source_system": "home_office"
}
```

Para acoes de lider, use `grant_type=trusted_application_user`, enviando tambem uma prova Microsoft/Entra do lider em `user_assertion`. Esse token Microsoft deve ir apenas do backend Home Office para o microservico, nunca direto do navegador com o `client_secret`. O microservico valida a identidade do lider, resolve a `calendar_account` e aplica as permissoes do perfil configurado no painel admin.

Isso nao exige Microsoft Entra M2M e nao exige login individual dos funcionarios.

O backend Home Office deve armazenar o token opaco retornado pelo microservico em storage seguro server-side, renovar via `POST /api/auth/refresh` antes de `refresh_expires_at` e descartar o token antigo apos refresh. O `client_secret` local deve ser usado apenas em `POST /api/auth/token`, nao em cada chamada.

As permissoes de lideres/operadores seguem o mesmo modelo do Calendar Global. O Home Office pode criar, atualizar e deletar eventos em calendarios de terceiros quando os grants do microservico permitirem. `source_system=home_office` nao reduz nem amplia permissao por si so.

Estado atual validado: `/api/auth/token` ja emite token local para `trusted_application` e `trusted_application_user`. `GET /api/events`, `GET /api/events/{eventId}`, `GET /api/calendar-view`, `GET /api/sync-status`, escritas principais (`POST/PATCH/DELETE /api/events`), acoes Graph (`respond`, `cancel`, `forward`), `GET /api/events/{eventId}/telemetry` e rotas administrativas `/api/sync*` aceitam esse token local sem depender de Entra M2M. Para `/api/sync*`, use `trusted_application_user` quando houver operador humano; token local tecnico fica bloqueado por padrao.

## Fluxo real recomendado

### Criacao

1. Lider cria ou altera escala no sistema Home Office.
2. O backend Home Office autentica como integracao confiavel.
3. O sistema identifica o colaborador por `owner_email`.
4. Chama `POST /api/events`.
5. O microservico valida token, operacao e escopo do calendario alvo; `source_system` e contexto/auditoria.
6. O microservico faz bootstrap da conta se necessario.
7. O evento e persistido localmente.
8. O read model e atualizado.
9. Um job de publicacao no Graph e enfileirado.

O colaborador alvo nao precisa autenticar, autorizar ou ter sessao ativa.

## Categorias controladas no calendario

O microservico publica e reconhece categorias especificas no Microsoft Graph:

- `Home Office`: categoria obrigatoria para eventos de home office
- `Holiday`: categoria usada para feriados publicados pelo servico
- `No Home Office / Leave`: categoria usada para bloqueios como ausencia, atestado, ferias ou dia sem home office

Regra importante para o fluxo de home office:

- ao ler eventos vindos do calendario, o servico so classifica um item como `home_office` se a categoria `Home Office` estiver presente
- descobrir um evento com titulo parecido nao basta para o sistema de home office considera-lo como home office
- se a categoria `Home Office` nao existir no calendario do colaborador, o microservico a cria antes de publicar o evento

### Atualizacao

1. O sistema localiza o `eventId` interno do evento.
2. Chama `PATCH /api/events/{eventId}` com os campos alterados.
3. O microservico atualiza a base local e agenda o update externo.

### Remocao

1. O sistema localiza o `eventId` interno.
2. Chama `DELETE /api/events/{eventId}`.
3. O microservico aplica soft delete local e agenda a remocao externa.

## Bootstrap por email

O Home Office nao precisa cadastrar `calendar_accounts` manualmente.

Se `owner_email` ainda nao existir:

- o microservico cria a conta local
- tenta enriquecer a conta com snapshot organizacional
- persiste `organization_resolution_status`

## Contexto organizacional

Quando o Home Office ja conhece dados confiaveis do colaborador, pode enviar `organization` no write path.

Exemplo:

```json
{
  "owner_email": "employee@example.com",
  "event_type": "home_office",
  "title": "Home office day",
  "starts_at": "2026-04-01T09:00:00+00:00",
  "ends_at": "2026-04-01T18:00:00+00:00",
  "timezone": "UTC",
  "is_all_day": false,
  "organization": {
    "team_code": "TEAM-A",
    "team_name": "Team Alpha",
    "sector_code": "OPS",
    "sector_name": "Operations",
    "leader_email": "leader@example.com",
    "external_identifiers": {
      "employee_id": "EMP-001"
    }
  }
}
```

Regra importante:

- o `home_office` vem com `capabilities.organization_override=true` por padrao
- consumidores sem essa capability recebem `422 VALIDATION_FAILED` ao enviar `organization`

## Idempotencia

Se o sistema de origem puder reenviar a mesma operacao, use `idempotency_key`.

Exemplo de chave:

```text
home-office-employee@example.com-2026-04-01
```

Beneficio:

- evita duplicidade se o mesmo POST for reenviado

## Quando usar cada rota

### `POST /api/events`

Use quando o evento ainda nao existe no microservico.

### `PATCH /api/events/{eventId}`

Use quando o evento ja existe e voce quer manter o mesmo registro interno.

### `DELETE /api/events/{eventId}`

Use quando o evento nao deve mais existir.

### `GET /api/events`

Use para validar o detalhe canonico persistido.

### `GET /api/calendar-view`

Use para consultar a agenda de um colaborador dentro de uma janela.

## Exemplo real com `curl`

```bash
curl -X POST \
  -H "Authorization: Bearer <TOKEN_DO_MICROSERVICO>" \
  -H "X-Source-System: home_office" \
  -H "Content-Type: application/json" \
  -d '{
    "owner_email": "employee@example.com",
    "event_type": "home_office",
    "title": "Home office day",
    "description": "Wednesday remote work",
    "starts_at": "2026-04-01T09:00:00+00:00",
    "ends_at": "2026-04-01T18:00:00+00:00",
    "timezone": "UTC",
    "is_all_day": false,
    "idempotency_key": "home-office-employee@example.com-2026-04-01",
    "metadata": {
      "actor_email": "leader@example.com",
      "leader_email": "leader@example.com",
      "source_request_id": "home-office-request-123",
      "schedule_id": "schedule-2026-04"
    }
  }' \
  http://localhost:8080/api/events
```

## O que o Home Office nao deve fazer

- nao chamar `/api/sync-status`
- nao chamar endpoints `/api/sync/...`
- nao usar credencial de outra integracao; as permissoes devem ser configuradas no microservico, nao emprestadas por nome de aplicacao
- nao depender de leitura do Graph em tempo real
- nao usar `calendar_account_id` como identificador funcional principal

## Guia rapido de troubleshooting

### `422` pedindo conta para `home_office`

Verifique se pelo menos um destes campos foi enviado:

- `owner_email`
- `calendar_account_id`

### `403` ao enviar `organization`

Verifique se a chamada esta autenticada como `home_office`.

### Evento criado, mas nao aparece no Outlook

Confirme:

- o job de publicacao foi criado
- a fila `sync` ou `default` esta sendo consumida
- nao houve falha de integracao com Graph
- a categoria `Home Office` existe no calendario e foi aplicada ao evento

Para diagnostico operacional, o suporte deve usar uma integracao/usuario com `sync.read` ou permissoes administrativas explicitas, independentemente do nome da aplicacao.
