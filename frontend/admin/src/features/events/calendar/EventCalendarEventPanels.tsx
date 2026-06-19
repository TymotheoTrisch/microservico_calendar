import { Clock, Database, Expand, Mail, User, X } from 'lucide-react';
import { formatOperationalDateTime } from '../../../shared/formatters/dateTime';
import { sourceSystemLabel, useSourceSystemOptions } from '../../../shared/hooks/useSourceSystemOptions';
import { displayEventTitle, eventAccountLabel, eventOwnerLabel, eventTimeRange, eventTypeLabel, statusLabel } from './eventCalendarFormatters';
import type { CalendarEvent } from './eventCalendarTypes';
import { ModalField, PreviewLine, TextBlock } from './EventCalendarControls';

export function EventQuickView({ event, onClose, onExpand }: { event: CalendarEvent; onClose: () => void; onExpand: () => void }) {
  const sourceOptions = useSourceSystemOptions();

  return (
    <aside className="fixed right-6 top-24 z-40 w-[min(360px,calc(100vw-32px))] overflow-hidden rounded-lg border border-border bg-white text-ink shadow-2xl">
      <header className="flex items-start justify-between gap-3 border-b border-border px-4 py-3">
        <div className="min-w-0">
          <p className="truncate text-xs font-semibold uppercase tracking-wide text-slate-500">Evento</p>
          <h3 className="mt-1 truncate text-base font-semibold" title={displayEventTitle(event)}>{displayEventTitle(event)}</h3>
        </div>
        <div className="flex shrink-0 items-center gap-1">
          <button type="button" className="rounded p-1.5 text-slate-500 hover:bg-slate-100 hover:text-ink" aria-label="Expandir evento" title="Expandir evento" onClick={onExpand}>
            <Expand className="h-4 w-4" />
          </button>
          <button type="button" className="rounded p-1.5 text-slate-500 hover:bg-slate-100 hover:text-ink" aria-label="Fechar" onClick={onClose}>
            <X className="h-4 w-4" />
          </button>
        </div>
      </header>
      <div className="space-y-3 p-4 text-sm">
        <PreviewLine icon={<Clock className="h-4 w-4" />} value={eventTimeRange(event)} />
        <PreviewLine icon={<User className="h-4 w-4" />} value={eventOwnerLabel(event)} />
        <PreviewLine icon={<Database className="h-4 w-4" />} value={eventAccountLabel(event)} />
        <PreviewLine icon={<Mail className="h-4 w-4" />} value={`Origem: ${sourceSystemLabel(event.source_system, sourceOptions)}`} />
        <div className="rounded-md border border-border bg-slate-50 p-3">
          <div className="grid gap-2 sm:grid-cols-2">
            <TextBlock label="Status" value={statusLabel(event.status)} />
            <TextBlock label="Publicação" value={statusLabel(String(event.publication_diagnostics.state ?? ''))} />
          </div>
        </div>
      </div>
    </aside>
  );
}

export function EventModal({ event, onClose }: { event: CalendarEvent; onClose: () => void }) {
  const sourceOptions = useSourceSystemOptions();

  return (
    <div className="fixed inset-0 z-50 flex items-start justify-center bg-slate-900/25 px-4 py-10">
      <section className="w-full max-w-4xl overflow-hidden rounded-lg border border-border bg-white text-ink shadow-2xl">
        <header className="flex items-center justify-between gap-4 border-b border-border bg-slate-50 px-5 py-4">
          <div className="min-w-0">
            <p className="truncate text-xs font-semibold uppercase tracking-wide text-slate-500">Evento do calendário</p>
            <h2 className="mt-1 truncate text-xl font-semibold">{displayEventTitle(event)}</h2>
            <p className="mt-1 truncate text-sm text-slate-600">{eventOwnerLabel(event)}</p>
          </div>
          <button type="button" className="rounded p-2 text-slate-500 hover:bg-white hover:text-ink" aria-label="Fechar" onClick={onClose}>
            <X className="h-5 w-5" />
          </button>
        </header>

        <div className="grid gap-0 lg:grid-cols-[minmax(0,1fr)_320px]">
          <div className="space-y-5 p-5">
            <ModalField icon={<Clock className="h-5 w-5" />} label="Período" value={eventTimeRange(event)} />
            <ModalField icon={<User className="h-5 w-5" />} label="Responsável" value={eventOwnerLabel(event)} />
            <ModalField icon={<Mail className="h-5 w-5" />} label="Origem" value={sourceSystemLabel(event.source_system, sourceOptions)} />
            <ModalField icon={<Database className="h-5 w-5" />} label="Conta Outlook" value={eventAccountLabel(event)} />

            <div className="rounded-lg border border-border bg-slate-50 p-4">
              <p className="mb-3 text-xs font-semibold uppercase tracking-wide text-slate-500">Organização</p>
              <div className="grid gap-3 sm:grid-cols-2">
                <TextBlock label="Equipe" value={event.team_name ?? event.team_code ?? 'Sem equipe'} />
                <TextBlock label="Setor" value={event.sector_name ?? event.sector_code ?? 'Sem setor'} />
              </div>
            </div>

            <div className="rounded-lg border border-border bg-white p-4">
              <p className="mb-3 text-xs font-semibold uppercase tracking-wide text-slate-500">Dados técnicos principais</p>
              <div className="grid gap-3 sm:grid-cols-2">
                <TextBlock label="ID do evento" value={event.id} mono />
                <TextBlock label="Conta Outlook ID" value={event.calendar_account_id ?? '-'} mono />
                <TextBlock label="Fuso horário" value={event.timezone ?? '-'} />
                <TextBlock label="Excluído em" value={event.deleted_at ? formatOperationalDateTime(event.deleted_at) : '-'} />
              </div>
            </div>
          </div>

          <aside className="border-t border-border bg-slate-50 p-5 lg:border-l lg:border-t-0">
            <p className="mb-3 text-xs font-semibold uppercase tracking-wide text-slate-500">Estado operacional</p>
            <div className="space-y-3">
              <TextBlock label="Status local" value={statusLabel(event.status)} />
              <TextBlock label="Publicação" value={statusLabel(String(event.publication_diagnostics.state ?? ''))} />
              <TextBlock label="Operação Graph" value={statusLabel(String(event.publication_diagnostics.operation_state ?? ''))} />
              <TextBlock label="Código da operação" value={event.publication_diagnostics.error_code ?? '-'} />
              <TextBlock label="Permite nova tentativa" value={event.publication_diagnostics.retryable == null ? '-' : event.publication_diagnostics.retryable ? 'Sim' : 'Não'} />
              <TextBlock label="Tipo" value={eventTypeLabel(event.event_type)} />
            </div>
          </aside>
        </div>
      </section>
    </div>
  );
}
