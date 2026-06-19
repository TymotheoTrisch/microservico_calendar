import { formatOperationalDateTime } from '../../shared/formatters/dateTime';
import { sourceSystemLabel } from '../../shared/hooks/useSourceSystemOptions';
import { entityOptions, metadataValueLabels, operationOptions, providerOptions, statusLabels } from './auditLogOptions';
import type { AuditRecord } from './auditLogTypes';

export function entityLink(type: string, id: string): string | null {
  if (!id) return null;
  if (type === 'calendar_event') return `/admin/events/${id}`;
  if (type === 'sync_job') return `/admin/jobs/${id}`;
  if (type === 'calendar_event_reconciliation_finding') return `/admin/reconciliation/${id}`;
  return null;
}

export function formatEntityType(value: unknown): string {
  const raw = text(value);
  return Object.fromEntries(entityOptions)[raw] ?? (raw.replace(/_/g, ' ') || 'Entidade não informada');
}

export function formatOperation(value: unknown): string {
  const raw = text(value);
  return Object.fromEntries(operationOptions)[raw] ?? (raw.replace(/_/g, ' ') || '-');
}

export function formatStatus(value: unknown): string {
  const raw = text(value);
  return statusLabels[raw] ?? (raw.replace(/_/g, ' ') || '-');
}

export function formatSource(value: unknown): string {
  const raw = text(value);
  return sourceSystemLabel(raw);
}

export function formatProvider(value: unknown): string {
  const raw = text(value);
  return Object.fromEntries(providerOptions)[raw] ?? (raw.replace(/_/g, ' ') || 'Provedor não informado');
}

export function formatDuration(value: unknown): string {
  if (typeof value !== 'number') return 'Não medido';
  if (value < 1000) return `${value} ms`;
  return `${(value / 1000).toLocaleString('pt-BR', { maximumFractionDigits: 2 })} s`;
}

export function formatDate(value: unknown): string {
  return formatOperationalDateTime(value);
}

export function numberValue(value: unknown): number | null {
  return typeof value === 'number' ? value : null;
}

export function auditLogForDisplay(log: AuditRecord): Record<string, unknown> {
  return {
    id: log.id,
    data: formatDate(log.created_at),
    operacao: formatOperation(log.operation_type),
    tipo_da_entidade: formatEntityType(log.entity_type),
    id_da_entidade: text(log.entity_id) || null,
    status: formatStatus(log.status),
    duracao: formatDuration(log.duration_ms),
    origem: formatSource(log.source_system),
    provedor: formatProvider(log.provider),
    id_da_requisicao: text(log.request_id) || null,
    id_de_correlacao: text(log.correlation_id) || null,
    codigo_do_erro: text(log.error_code) || null,
    mensagem_do_erro: text(log.error_message) || null,
    metadados: translateMetadata(log.metadata),
  };
}

export function translateMetadata(value: unknown): unknown {
  if (Array.isArray(value)) {
    return value.map(translateMetadata);
  }

  if (value === null || value === undefined || typeof value !== 'object') {
    return translateMetadataValue(value);
  }

  return Object.fromEntries(
    Object.entries(value as Record<string, unknown>).map(([key, item]) => [key, translateMetadataField(key, item)]),
  );
}

function translateMetadataField(key: string, value: unknown): unknown {
  if (key === 'recommended_action') {
    return formatRecommendedAction(value);
  }

  if (key === 'finding_code') {
    return formatFindingCode(value);
  }

  if (key === 'reason') {
    return translateMetadataValue(value);
  }

  if (key === 'status') {
    return formatStatus(value);
  }

  if (key === 'operation_type') {
    return formatOperation(value);
  }

  if (key === 'entity_type') {
    return formatEntityType(value);
  }

  if (key === 'source_system') {
    return formatSource(value);
  }

  if (key === 'provider') {
    return formatProvider(value);
  }

  return translateMetadata(value);
}

function translateMetadataValue(value: unknown): unknown {
  const raw = text(value);

  return raw ? metadataValueLabels[raw] ?? value : value;
}

function formatRecommendedAction(value: unknown): string {
  const raw = text(value);
  const labels: Record<string, string> = {
    mark_requires_manual_review: 'Requer revisão manual',
    none: 'Nenhuma ação',
    refresh_publication_diagnostics: 'Atualizar diagnóstico de publicação',
    rehydrate_event: 'Reidratar evento',
    reprocess_failed_job: 'Reprocessar job com falha',
    run_range_sync: 'Executar sync por intervalo',
  };

  return labels[raw] ?? (raw.replace(/_/g, ' ') || '-');
}

function formatFindingCode(value: unknown): string {
  const raw = text(value);
  const labels: Record<string, string> = {
    completed_job_without_graph_link: 'Job concluído sem vínculo Graph',
    delete_pending_too_long: 'Exclusão pendente há muito tempo',
    event_soft_deleted_but_link_active: 'Evento excluído localmente com vínculo Graph ativo',
    failed_operation: 'Operação falhou',
    graph_auth_failed: 'Falha de autenticação no Graph',
    graph_event_without_publication_job: 'Evento Graph sem job de publicação',
    graph_payload_limited: 'Payload Graph limitado',
    graph_throttled: 'Graph limitou requisições',
    incremental_sync_failed: 'Sync incremental falhou',
    last_sync_failed: 'Último sync falhou',
    link_deleted_with_active_event: 'Vínculo Graph excluído com evento ativo',
    missing_graph_link: 'Vínculo Graph ausente',
    organization_unresolved: 'Organização não resolvida',
    pending_too_long: 'Pendente há muito tempo',
    processing_stale: 'Processamento parado',
    retrying_too_long: 'Retentativa há muito tempo',
    sync_checkpoint_expired: 'Checkpoint de sync expirou',
    sync_checkpoint_missing: 'Checkpoint de sync ausente',
    timezone_unmapped: 'Fuso horário não mapeado',
  };

  return labels[raw] ?? (raw.replace(/_/g, ' ') || '-');
}

export function text(value: unknown): string {
  return typeof value === 'string' ? value : '';
}
