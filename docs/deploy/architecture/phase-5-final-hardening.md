# Fase 5 - Fechamento Final (Feriados, Blackout, Seguranca e Observabilidade)

## Escopo concluido

Esta fase conclui os fluxos especiais de dominio e endurece o servico para operacao real sem quebrar os contratos REST existentes.

## Dominio e reconciliacao

- `holiday` com reconciliacao completa por `calendar_account_id`:
  - somente no Graph: persistido/atualizado localmente;
  - somente no sistema: publicado no Graph e vinculado via `event_links`;
  - em ambos: prevalece Graph sobre o estado local.
- `blackout_period` com autoridade interna:
  - `sync_enabled=true`: publica create/update/delete no Graph por jobs assincronos;
  - `sync_enabled=false`: permanece local (sem publicacao);
  - mudancas externas no Graph nao sobrescrevem o estado local.
- Politica de autoridade consolidada no dominio para:
  - sobrescrita por Graph (`holiday`, `personal_event`);
  - tipos internos nao sobrescriveis (`home_office`, `blackout_period`);
  - publicacao interna opcional por tipo/sync flag.

## Seguranca e autorizacao

- Autenticacao interna final por token estatico de consumidor.
- Autorizacao por escopo nas rotas internas:
  - `events.read`
  - `events.write`
  - `sync.read`
  - `sync.admin`
- Restricao adicional para sync administrativo: consumidor `calendar_global`.
- Rate limiting interno por consumidor e rota com Redis (`INTERNAL_RATE_LIMIT_PER_MINUTE`, `INTERNAL_RATE_LIMIT_DECAY_SECONDS`).
- Sanitizacao e masking centralizados para dados sensiveis em logs e trilhas tecnicas.
- Sanitizacao aplicada na estrutura final do log (`message`, `context` e `extra`) para evitar vazamento residual de tokens/segredos.

## Observabilidade e auditoria

- Logs estruturados em JSON com os campos:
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
  - `error_message` sanitizada
- Auditoria por consumidor, operacao e resultado para:
  - comandos de eventos;
  - solicitacoes administrativas de sync;
  - conflitos/decisoes de autoridade no incremental.
- Falhas relevantes registradas em `integration_errors` e `audit_logs`.

## Contratos e endpoints

Sem quebra de contrato publico:

- `POST /api/events`
- `PATCH /api/events/{id}`
- `DELETE /api/events/{id}`
- `GET /api/events`
- `GET /api/calendar-view`
- `GET /api/sync-status`
- `POST /api/sync/accounts/{calendarAccountId}/full`
- `POST /api/sync/accounts/{calendarAccountId}/incremental`
- `POST /api/sync/jobs/{syncJobId}/reprocess`

Regra adicional de consistencia:
- `PATCH /api/events/{id}` agora valida o intervalo final apos merge parcial; se `ends_at <= starts_at`, responde `422` (`VALIDATION_FAILED`).

Completude operacional adicional:
- reprocessamento administrativo cobre tipos de job de sync de conta e jobs de escrita Graph ja existentes (`graph_home_office_*` e `graph_blackout_period_*`), mantendo o mesmo contrato HTTP (`202 Accepted`).

## Decisao tecnica deferida (acoplamento Application/Integrations)

- O acoplamento atual de `Application` com DTOs de `Integrations/MicrosoftGraph` foi mantido nesta correcao para evitar ripple transversal em contratos/testes.
- Motivo do defer: risco baixo imediato apos patch de seguranca, versus alto impacto de refatoracao ampla fora do escopo corretivo.
- Direcao futura recomendada: introduzir fronteira estavel de DTOs/contratos no `Application` para reduzir dependencia direta do namespace de integracao.

## Checklist de fechamento

- [x] autoridade por tipo de evento consolidada e coberta por regressao
- [x] reconciliacao completa de `holiday`
- [x] fluxo completo de `blackout_period`
- [x] auth interna e autorizacao por escopo
- [x] rate limiting interno
- [x] sanitizacao/masking de dados sensiveis
- [x] auditoria por consumidor/operacao/resultado
- [x] logs estruturados completos
- [x] documentacao tecnica/local atualizada
