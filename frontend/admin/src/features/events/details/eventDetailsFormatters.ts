import { formatOperationalDateTime } from '../../../shared/formatters/dateTime';
import type { AdminEventDetail } from '../../../types/admin';

export function eventActionState(detail: AdminEventDetail) {
  const diagnostics = detail.publication_diagnostics ?? {};
  const flags = Array.isArray(diagnostics.flags) ? diagnostics.flags.map(String) : [];
  const metadata = typeof detail.event.metadata === 'object' && detail.event.metadata !== null ? detail.event.metadata as Record<string, unknown> : {};

  return {
    canReprocess: detail.summary.has_failed_operation && detail.summary.recommended_action === 'reprocess_failed_job',
    canRehydrate:
      detail.summary.recommended_action === 'rehydrate_event'
      || flags.includes('graph_payload_limited')
      || flags.includes('external_event_incomplete')
      || metadata.graph_payload_limited === true
      || metadata.graph_payload_limited === 'true',
    canRepair: detail.summary.recommended_action === 'repair_missing_graph_link',
  };
}

export function prioritizedEntries(data: Record<string, unknown>): Array<[string, unknown]> {
  const hiddenKeys = new Set([
    'id',
    'event_id',
    'calendar_event_id',
    'calendar_account_id',
    'provider_event_id',
    'request_id',
    'correlation_id',
    'metadata',
    'payload',
    'raw_payload',
  ]);
  const preferred = [
    'job_type',
    'operation',
    'operation_type',
    'status',
    'error_code',
    'severity',
    'retryable',
    'created_at',
    'started_at',
    'completed_at',
    'updated_at',
    'occurred_at',
    'message',
  ];
  const entries = scalarEntries(data).filter(([key]) => !hiddenKeys.has(key));
  const byKey = new Map(entries);
  const ordered = preferred.flatMap((key) => byKey.has(key) ? [[key, byKey.get(key)] as [string, unknown]] : []);
  const rest = entries.filter(([key]) => !preferred.includes(key));

  return [...ordered, ...rest];
}

export function scalarEntries(data: Record<string, unknown>): Array<[string, unknown]> {
  return Object.entries(data).filter(([, value]) => value !== null && value !== undefined && typeof value !== 'object');
}

export function formatRecordValue(key: string, value: unknown): string {
  if (isDateKey(key)) {
    return formatOperationalDateTime(value);
  }

  if (typeof value === 'boolean') {
    return value ? 'Sim' : 'Não';
  }

  return translateValue(key, value);
}

export function formatTechnicalValue(value: unknown, key?: string): string {
  if (value === null || value === undefined || value === '') {
    return '-';
  }

  if (typeof value === 'boolean') {
    return value ? 'Sim' : 'Não';
  }

  if (typeof value === 'object') {
    if (Array.isArray(value)) {
      return value.length === 0 ? 'Nenhum item' : `${value.length} itens`;
    }

    return `${Object.keys(value as Record<string, unknown>).length} campos`;
  }

  const text = key ? translateValue(key, value) : String(value);

  return /^\d{4}-\d{2}-\d{2}T/.test(text) ? formatOperationalDateTime(text) : text;
}

export function formatRecordSubtitle(item: Record<string, unknown>): string {
  if (item.status != null) {
    return String(item.status);
  }

  return formatOperationalDateTime(item.created_at ?? item.updated_at ?? item.occurred_at);
}

export function formatDate(value: unknown): string {
  return formatOperationalDateTime(value);
}

export function toRecord(value: unknown): Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value) ? value as Record<string, unknown> : {};
}

export function isIdentifierKey(key: string): boolean {
  return key === 'id' || key.endsWith('_id') || key.endsWith('_code') || key.includes('reference') || key.includes('provider_event');
}

export function failureSourceLabel(detail: AdminEventDetail): string {
  const labels: Record<string, string> = {
    publication_diagnostics: 'Diagnóstico',
    sync_job: 'Trabalho Graph',
    integration_error: detail.summary.has_residual_failure ? 'Erro histórico' : 'Erro de integração',
  };

  return labels[String(detail.summary.failure_source ?? '')] ?? '-';
}

export function fieldLabel(key: string): string {
  const labels: Record<string, string> = {
    id: 'ID',
    calendar_account_id: 'Conta Outlook',
    owner_email: 'Responsável',
    source_system: 'Origem',
    event_type: 'Tipo de evento',
    starts_at: 'Início',
    ends_at: 'Fim',
    timezone: 'Fuso horário',
    status: 'Status',
    deleted_at: 'Excluído em',
    team_code: 'Código da equipe',
    team_name: 'Equipe',
    sector_code: 'Código do setor',
    sector_name: 'Setor',
    leader_email: 'Líder',
    organization_resolution_status: 'Resolução da organização',
    idempotency_key: 'Chave de idempotência',
    external_reference: 'Referência externa',
    provider: 'Provedor',
    provider_event_id: 'Evento no provedor',
    link_status: 'Status do vínculo',
    job_type: 'Tipo do trabalho',
    operation: 'Operação',
    operation_type: 'Tipo da operação',
    queue: 'Fila',
    attempts: 'Tentativas',
    error_code: 'Código do erro',
    error_message: 'Mensagem do erro',
    retryable: 'Permite nova tentativa',
    created_at: 'Criado em',
    updated_at: 'Atualizado em',
    started_at: 'Iniciado em',
    completed_at: 'Concluído em',
    occurred_at: 'Ocorrido em',
    last_synced_at: 'Última sincronização',
    last_attempted_at: 'Última tentativa',
    last_success_at: 'Último sucesso',
    sync_history_count: 'Histórico de sincronização',
    operation_state: 'Estado da operação',
    operation_job_status: 'Status do trabalho da operação',
    operation_error_code: 'Erro da operação',
    operation_retryable: 'Operação permite nova tentativa',
    operation_last_attempted_at: 'Última tentativa da operação',
    graph_link_status: 'Status do vínculo Graph',
    title: 'Título',
    description: 'Descrição',
    authority: 'Autoridade',
    is_all_day: 'Dia inteiro',
    response_requested: 'Resposta solicitada',
    allow_new_time_proposals: 'Permite proposta de novo horário',
    hide_attendees: 'Ocultar participantes',
    importance: 'Importância',
    sensitivity: 'Sensibilidade',
    show_as: 'Mostrar como',
    is_online_meeting: 'Reunião online',
    online_meeting_provider: 'Provedor da reunião online',
  };

  return labels[key] ?? humanize(key);
}

export function translateValue(key: string, value: unknown): string {
  if (value === null || value === undefined || value === '') {
    return '-';
  }

  const text = String(value);
  const technicalKeys = new Set(['id', 'calendar_account_id', 'provider_event_id', 'external_reference', 'idempotency_key']);

  if (technicalKeys.has(key) || key.endsWith('_id') || key.endsWith('_code')) {
    return text;
  }

  const labels: Record<string, string> = {
    active: 'Ativo',
    cancelled: 'Cancelado',
    linked: 'Vinculado',
    updated: 'Atualizado',
    pending: 'Pendente',
    processing: 'Processando',
    completed: 'Concluído',
    failed: 'Falhou',
    retrying: 'Tentando novamente',
    deleted: 'Excluído',
    not_applicable: 'Não aplicável',
    microsoft_graph: 'Microsoft Graph',
    calendar_global: 'Calendar Global',
    home_office: 'Home Office',
    personal_event: 'Evento pessoal',
    blackout_period: 'Bloqueio',
    holiday: 'Feriado',
    internal_optional_publication: 'Publicação interna opcional',
    external_source: 'Fonte externa',
    resolved: 'Resolvido',
    unresolved: 'Não resolvido',
    entra_dynamic: 'Entra dinâmico',
    graph_calendar_global_create: 'Criar evento no Graph',
    graph_calendar_global_update: 'Atualizar evento no Graph',
    graph_calendar_global_delete: 'Excluir evento no Graph',
    graph_calendar_global_respond: 'Responder evento no Graph',
    graph_calendar_global_cancel: 'Cancelar evento no Graph',
    graph_calendar_global_forward: 'Encaminhar evento no Graph',
    sync_incremental_account: 'Sincronização incremental da conta',
    sync_full_account: 'Sincronização completa da conta',
    sync_range_account: 'Sincronização por período da conta',
  };

  return labels[text] ?? text;
}

export function organizationName(name: unknown, fallback: string): string {
  return typeof name === 'string' && name !== '' ? name : fallback;
}

export function formatEventType(value: string): string {
  const labels: Record<string, string> = {
    home_office: 'Home Office',
    personal_event: 'Evento pessoal',
    blackout_period: 'Bloqueio',
    holiday: 'Feriado',
  };

  return labels[value] ?? value;
}

export function translateRecommendedAction(value: string): string {
  const labels: Record<string, string> = {
    none: 'Nenhuma ação',
    wait_for_worker: 'Aguardar worker',
    reprocess_failed_job: 'Reprocessar trabalho falho',
    repair_missing_graph_link: 'Reparar link Graph ausente',
    check_publication_error: 'Verificar erro de publicação',
    run_range_sync: 'Executar sincronização por intervalo',
    event_already_deleted: 'Evento já excluído',
    rehydrate_event: 'Reidratar dados do evento',
  };

  return labels[value] ?? value;
}

function isDateKey(key: string): boolean {
  return ['created_at', 'updated_at', 'started_at', 'completed_at', 'finished_at', 'last_synced_at', 'occurred_at'].includes(key);
}

function humanize(value: string): string {
  return value.replace(/_/g, ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
}
