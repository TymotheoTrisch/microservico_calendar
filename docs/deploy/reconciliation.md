# Reconciliação operacional Calendar Global

O Reconciliation Engine identifica inconsistências locais entre eventos Calendar Global, links Graph, jobs, checkpoints e diagnostics. Ele não faz leitura Graph em telas GET e não executa reparo destrutivo.

## Problemas detectados

- `missing_graph_link`: evento Calendar Global ativo sem link Microsoft Graph ativo.
- `link_deleted_with_active_event`: link marcado como `deleted` enquanto o evento local segue ativo.
- `completed_job_without_graph_link`: job Graph completo sem link Graph persistido.
- `failed_operation`: job/diagnostic com falha ou retry.
- `retrying_too_long`, `pending_too_long`, `processing_stale`: jobs ativos além do limite operacional.
- `graph_payload_limited` e `external_event_incomplete`: evento importado com payload limitado ou incompleto.
- `calendar_global_without_publication_job`: evento Calendar Global sem link e sem job de publicação.
- `event_soft_deleted_but_link_active`: evento local soft-deletado com link Graph ativo.
- `delete_pending_too_long`: exclusão Graph pendente por tempo excessivo.
- `organization_unresolved`: snapshot de equipe/setor pendente, conflito ou não resolvido.
- `timezone_unmapped`: timezone Graph caiu em fallback.
- `sync_checkpoint_missing`: conta sem checkpoint local.
- `last_sync_failed`: último sync da conta falhou.

## Severidades

- `info`: achado informativo.
- `warning`: requer acompanhamento operacional.
- `error`: precisa ação ou investigação.
- `critical`: risco alto de divergência local/Graph.

## Ações seguras

- `reprocess_failed_job`: cria novo job a partir do último job falho reprocessável.
- `rehydrate_event`: agenda job `admin_event_rehydrate`.
- `run_range_sync`: agenda sync range para a conta e período do evento.
- `mark_requires_manual_review`: registra que a correção automática não é segura.
- `refresh_publication_diagnostics`: recalcula análise local.

## Scheduler

A reconciliação pode rodar automaticamente pelo Laravel Scheduler. O agendamento usa `calendar:reconcile-events --apply`, respeita limite de lote e usa `withoutOverlapping`.

Variáveis:

- `RECONCILIATION_SCHEDULER_ENABLED=false`
- `RECONCILIATION_SCHEDULER_INTERVAL_MINUTES=15`
- `RECONCILIATION_BATCH_SIZE=500`
- `RECONCILIATION_AUTO_REPAIR_ENABLED=false`
- `RECONCILIATION_STALE_PROCESSING_MINUTES=30`
- `RECONCILIATION_AUTO_REPAIR_CODES=failed_operation,graph_payload_limited`
- `RECONCILIATION_MANUAL_ONLY_CODES=missing_graph_link,event_soft_deleted_but_link_active,completed_job_without_graph_link`

O auto-repair nunca roda por padrão. Mesmo com `--auto-repair`, a execução só dispara ações quando `RECONCILIATION_AUTO_REPAIR_ENABLED=true` e a política central permitir o `finding_code`.

## Lifecycle

Estados persistidos:

- `open`: problema ativo.
- `running_action`: ação segura em execução.
- `resolved`: problema não foi mais detectado.
- `ignored`: finding revisado e ignorado manualmente.
- `failed_repair`: ação segura falhou.
- `reopened`: problema resolvido voltou a aparecer.

Um finding aberto é atualizado sem duplicação. Um finding resolvido que reaparece vira `reopened`. Findings `ignored` não são reabertos automaticamente; o sistema atualiza `last_seen_at` e registra auditoria se o problema persistir.

## Política de auto-repair

`ReconciliationRepairPolicy` centraliza a decisão por código:

- `failed_operation`: permitido apenas quando há job reprocessável.
- `graph_payload_limited`: permitido via reidratação.
- `external_event_incomplete`: permitido via reidratação.
- `missing_graph_link`, `event_soft_deleted_but_link_active` e `completed_job_without_graph_link`: revisão manual.
- `delete_pending_too_long`: revisão manual.

## Ações proibidas nesta fase

- Recriar evento no Graph sem link confiável.
- Sobrescrever evento local com dados Graph sem correlação segura.
- Usar `external_reference` como fallback para mutação Graph.
- Deletar no Graph sem link ativo.
- Apagar dados locais para mascarar divergência.

## CLI

Dry-run, sem escrita:

```powershell
docker compose exec -T app php artisan calendar:reconcile-events --dry-run --limit=100
```

Persistir findings:

```powershell
docker compose exec -T app php artisan calendar:reconcile-events --apply --limit=100
```

Executar somente ações auto-repairable e safe-to-run:

```powershell
docker compose exec -T app php artisan calendar:reconcile-events --apply --auto-repair --severity=error
```

Filtros disponíveis:

- `--owner-email=`
- `--calendar-account-id=`
- `--event-id=`
- `--from=`
- `--to=`
- `--severity=`
- `--status=open`
- `--only-auto-repairable`
- `--manual-review-only`
- `--json`
- `--limit=`

A saída inclui `scanned`, `created`, `updated`, `resolved`, `reopened`, `ignored_skipped`, `auto_repair_attempted`, `auto_repair_succeeded`, `auto_repair_failed` e `duration_ms`.

## Admin API

- `GET /api/admin/reconciliation/summary`
- `GET /api/admin/reconciliation/alerts`
- `POST /api/admin/reconciliation/alerts/{id}/acknowledge`
- `GET /api/admin/reconciliation/findings`
- `GET /api/admin/reconciliation/findings/{id}`
- `POST /api/admin/reconciliation/events/{eventId}/analyze`
- `POST /api/admin/reconciliation/findings/{id}/run-action`
- `POST /api/admin/reconciliation/findings/{id}/ignore`

Permissões:

- `admin.reconciliation.read`
- `admin.reconciliation.execute`
- `admin.reconciliation.ignore`

## Painel admin

O menu **Reconciliação** exibe cards executivos, status de scheduler e auto-repair, top finding codes, alertas abertos, filtros rápidos e a lista de findings persistidos. O dashboard principal também mostra findings abertos, críticos e alertas.

Use **Executar** apenas quando o painel indicar ação segura. Use **Ignorar** para achados revisados manualmente e sem ação necessária.

## Alertas

A base `reconciliation_alerts` registra:

- `critical_findings_detected`
- `auto_repair_failed`
- `scheduler_failed`
- `stale_processing_findings`

Alertas podem ser reconhecidos pelo painel. Integração real com Teams ou email fica fora desta fase; a tabela cria a base operacional sem acoplar canal externo.
