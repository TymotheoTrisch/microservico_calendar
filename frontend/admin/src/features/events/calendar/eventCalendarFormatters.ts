import { timeLabel } from './eventCalendarDateUtils';
import { isAllDay } from './eventCalendarLayout';
import type { CalendarEvent } from './eventCalendarTypes';

export function eventTone(event: CalendarEvent): string {
  if (event.deleted_at || event.status === 'cancelled') return 'border-slate-200 bg-slate-100 text-slate-600';
  if (event.publication_diagnostics.operation_state === 'failed') return 'border-red-200 bg-red-50 text-red-800';
  if (event.publication_diagnostics.state === 'pending') return 'border-amber-200 bg-amber-50 text-amber-800';
  if (event.event_type === 'home_office') return 'border-sky-200 bg-sky-50 text-sky-800';
  if (event.event_type === 'holiday') return 'border-violet-200 bg-violet-50 text-violet-800';
  return 'border-teal-200 bg-teal-50 text-teal-800';
}

export function eventTimeRange(event: CalendarEvent): string {
  if (isAllDay(event)) return 'Dia inteiro';

  return `${timeLabel(event.startDate)} - ${timeLabel(event.endDate)}`;
}

export function displayEventTitle(event: CalendarEvent): string {
  return event.title || '(Sem título)';
}

export function eventOwnerLabel(event: CalendarEvent): string {
  return event.owner_email ?? 'Sem responsável';
}

export function eventAccountLabel(event: CalendarEvent): string {
  return event.calendar_account_id ?? 'Sem conta vinculada';
}

export function statusLabel(value: string): string {
  const labels: Record<string, string> = {
    active: 'Ativo',
    cancelled: 'Cancelado',
    linked: 'Vinculado',
    updated: 'Atualizado',
    pending: 'Pendente',
    processing: 'Processando',
    failed: 'Falhou',
    retrying: 'Tentando novamente',
    deleted: 'Excluído',
    not_applicable: 'Não aplicável',
    null: 'Não informado',
    undefined: 'Não informado',
    '': 'Não informado',
  };

  return labels[value] ?? value;
}

export function eventTypeLabel(value: string): string {
  const labels: Record<string, string> = {
    home_office: 'Home Office',
    personal_event: 'Evento pessoal',
    blackout_period: 'Bloqueio',
    holiday: 'Feriado',
  };

  return labels[value] ?? value;
}
