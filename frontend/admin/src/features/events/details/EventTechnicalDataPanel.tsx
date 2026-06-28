import { useState } from 'react';
import { CalendarDays, ClipboardList, Code2, Link2 } from 'lucide-react';
import { EventStatusBadge, OperationStateBadge, PublicationStateBadge, SourceSystemBadge } from '../EventBadges';
import { StatusBadge } from '../../../shared/components/StatusBadge';
import { JsonPreview } from '../../../shared/components/JsonPreview';
import type { AdminEventDetail } from '../../../types/admin';
import {
  formatDate,
  scalarEntries,
  toRecord,
} from './eventDetailsFormatters';
import type { TechnicalTab } from './eventDetailsTypes';
import {
  CompactFieldGrid,
  PanelHeader,
  StatusTile,
  TechnicalField,
  TechnicalGroup,
  TruncatedValue,
} from './EventDetailPrimitives';

const technicalTabs: Array<{ key: TechnicalTab; label: string; description: string; icon: typeof CalendarDays }> = [
  { key: 'event', label: 'Evento completo', description: 'Campos funcionais e complementares', icon: CalendarDays },
  { key: 'event_json', label: 'JSON do evento', description: 'Retorno completo do evento', icon: Code2 },
  { key: 'identifiers', label: 'Identificadores técnicos', description: 'IDs e chaves de correlação', icon: Link2 },
  { key: 'diagnostics', label: 'Diagnóstico da publicação', description: 'Estado calculado da publicação', icon: ClipboardList },
  { key: 'publication', label: 'Publicação completa', description: 'Resumo persistido do vínculo externo', icon: Code2 },
];

export function TechnicalDataPanel({ detail }: { detail: AdminEventDetail }) {
  const [activeTab, setActiveTab] = useState<TechnicalTab>('event');
  const activeTabInfo = technicalTabs.find((tab) => tab.key === activeTab) ?? technicalTabs[0];

  return (
    <section className="overflow-hidden rounded-lg border border-border bg-surface shadow-sm">
      <PanelHeader title="Dados técnicos" description="Detalhes avançados organizados por contexto." />
      <div className="grid min-h-[25rem] divide-y divide-border lg:grid-cols-[240px_minmax(0,1fr)] lg:divide-x lg:divide-y-0">
        <nav className="bg-slate-50/70 p-3">
          <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-1">
            {technicalTabs.map((tab) => (
              <button
                key={tab.key}
                type="button"
                className={[
                  'flex min-w-0 items-start gap-3 rounded-md border px-3 py-3 text-left transition',
                  activeTab === tab.key ? 'border-accent bg-white shadow-sm' : 'border-transparent hover:border-border hover:bg-white',
                ].join(' ')}
                onClick={() => setActiveTab(tab.key)}
              >
                <tab.icon className={activeTab === tab.key ? 'mt-0.5 h-4 w-4 shrink-0 text-accent' : 'mt-0.5 h-4 w-4 shrink-0 text-slate-500'} aria-hidden="true" />
                <span className="min-w-0">
                  <span className="block truncate text-sm font-semibold text-ink" title={tab.label}>{tab.label}</span>
                  <span className="mt-0.5 block truncate text-xs text-slate-500" title={tab.description}>{tab.description}</span>
                </span>
              </button>
            ))}
          </div>
        </nav>

        <div className="min-w-0 p-4">
          <div className="mb-4 flex min-w-0 items-start justify-between gap-3">
            <div className="min-w-0">
              <h3 className="truncate text-base font-semibold text-ink" title={activeTabInfo.label}>{activeTabInfo.label}</h3>
              <p className="mt-0.5 text-sm text-slate-600">{activeTabInfo.description}</p>
            </div>
          </div>
          {activeTab === 'identifiers' ? <IdentifiersDetail detail={detail} /> : null}
          {activeTab === 'event' ? <EventCompleteDetail detail={detail} /> : null}
          {activeTab === 'event_json' ? <EventJsonDetail detail={detail} /> : null}
          {activeTab === 'diagnostics' ? <DiagnosticsDetail detail={detail} /> : null}
          {activeTab === 'publication' ? <PublicationDetail detail={detail} /> : null}
        </div>
      </div>
    </section>
  );
}

function IdentifiersDetail({ detail }: { detail: AdminEventDetail }) {
  const event = detail.event;

  return (
    <div className="grid gap-4 xl:grid-cols-2">
      <TechnicalGroup title="Evento e conta">
        <TechnicalField label="Evento" value={event.id} mono />
        <TechnicalField label="Conta Outlook" value={event.calendar_account_id} mono />
        <TechnicalField label="Referência externa" value={event.external_reference} mono />
      </TechnicalGroup>
      <TechnicalGroup title="Organização">
        <TechnicalField label="Código da equipe" value={event.team_code} mono />
        <TechnicalField label="Código do setor" value={event.sector_code} mono />
        <TechnicalField label="Líder" value={event.leader_email} />
      </TechnicalGroup>
      <TechnicalGroup title="Microsoft Graph" className="xl:col-span-2">
        <TechnicalField label="Provedor" fieldKey="provider" value={detail.event_link?.provider} />
        <TechnicalField label="Evento no provedor" value={detail.event_link?.provider_event_id} mono />
        <TechnicalField label="Status do vínculo" value={detail.event_link?.link_status} />
      </TechnicalGroup>
    </div>
  );
}

function EventCompleteDetail({ detail }: { detail: AdminEventDetail }) {
  const event = detail.event;
  const shown = new Set([
    'id',
    'title',
    'owner_email',
    'source_system',
    'status',
    'starts_at',
    'ends_at',
    'timezone',
    'is_all_day',
    'team_name',
    'sector_name',
    'created_at',
    'updated_at',
    'deleted_at',
  ]);
  const extraEntries = scalarEntries(event).filter(([key]) => !shown.has(key)).slice(0, 16);

  return (
    <div className="space-y-4">
      <div className="rounded-lg border border-border bg-slate-50 p-4">
        <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_220px]">
          <div className="min-w-0">
            <TruncatedValue value={String(event.title ?? '-')} className="text-lg font-semibold text-ink" />
            <TruncatedValue value={String(event.owner_email ?? 'sem owner')} className="mt-1 text-sm text-slate-600" />
            <div className="mt-3 flex flex-wrap gap-2">
              <EventStatusBadge value={String(event.status ?? '')} />
              <SourceSystemBadge value={String(event.source_system ?? '')} />
            </div>
          </div>
          <div className="min-w-0 rounded-md border border-border bg-white p-3">
            <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">Período</p>
            <TruncatedValue value={formatDate(event.starts_at)} className="mt-2 text-sm font-medium text-ink" />
            <TruncatedValue value={formatDate(event.ends_at)} className="mt-1 text-sm text-slate-600" />
          </div>
        </div>
      </div>

      <div className="grid gap-4 xl:grid-cols-2">
        <TechnicalGroup title="Agenda">
          <TechnicalField label="Dia inteiro" value={event.is_all_day} />
          <TechnicalField label="Fuso horário" value={event.timezone} />
          <TechnicalField label="Excluído em" value={event.deleted_at} />
        </TechnicalGroup>
        <TechnicalGroup title="Organização">
          <TechnicalField label="Equipe" value={event.team_name} />
          <TechnicalField label="Setor" value={event.sector_name} />
          <TechnicalField label="Resolução" value={event.organization_resolution_status} />
        </TechnicalGroup>
        <TechnicalGroup title="Controle" className="xl:col-span-2">
          <TechnicalField label="Criado em" value={event.created_at} />
          <TechnicalField label="Atualizado em" value={event.updated_at} />
          <TechnicalField label="Idempotência" value={event.idempotency_key} mono />
        </TechnicalGroup>
        {extraEntries.length > 0 ? (
          <TechnicalGroup title="Campos complementares" className="xl:col-span-2">
            <CompactFieldGrid entries={extraEntries} />
          </TechnicalGroup>
        ) : null}
      </div>
    </div>
  );
}

function EventJsonDetail({ detail }: { detail: AdminEventDetail }) {
  return <JsonPreview title="Retorno completo do evento" data={detail.event} defaultOpen layout="rows" />;
}

function DiagnosticsDetail({ detail }: { detail: AdminEventDetail }) {
  const diagnostics = toRecord(detail.publication_diagnostics);
  const flags = Array.isArray(diagnostics.flags) ? diagnostics.flags.map(String) : [];
  const shown = new Set([
    'state',
    'operation_state',
    'operation_type',
    'operation_job_status',
    'graph_link_status',
    'error_code',
    'operation_error_code',
    'retryable',
    'operation_retryable',
    'last_success_at',
    'last_attempted_at',
    'operation_last_attempted_at',
    'flags',
  ]);
  const extraEntries = scalarEntries(diagnostics).filter(([key]) => !shown.has(key)).slice(0, 16);

  return (
    <div className="space-y-4">
      <div className="grid gap-3 md:grid-cols-3">
        <StatusTile label="Estado" value={<PublicationStateBadge value={String(diagnostics.state ?? '') || null} />} help="Estado consolidado da publicação." />
        <StatusTile label="Operação" value={<OperationStateBadge value={String(diagnostics.operation_state ?? '') || null} />} help="Última operação Graph acionável." />
        <StatusTile label="Vínculo Graph" value={<StatusBadge value={String(diagnostics.graph_link_status ?? 'not_applicable')} />} help="Estado local do vínculo com o Graph." />
      </div>
      <div className="grid gap-4 xl:grid-cols-2">
        <TechnicalGroup title="Operação">
          <TechnicalField label="Tipo" value={diagnostics.operation_type} />
          <TechnicalField label="Status do trabalho" value={diagnostics.operation_job_status} />
          <TechnicalField label="Última tentativa" value={diagnostics.operation_last_attempted_at ?? diagnostics.last_attempted_at} />
          <TechnicalField label="Último sucesso" value={diagnostics.last_success_at} />
        </TechnicalGroup>
        <TechnicalGroup title="Erro e nova tentativa">
          <TechnicalField label="Erro" value={diagnostics.operation_error_code ?? diagnostics.error_code} />
          <TechnicalField label="Permite nova tentativa" value={diagnostics.operation_retryable ?? diagnostics.retryable} />
          <TechnicalField label="Histórico" value={diagnostics.sync_history_count} />
        </TechnicalGroup>
        {flags.length > 0 ? (
          <TechnicalGroup title="Sinalizadores" className="xl:col-span-2">
            <div className="flex flex-wrap gap-2">
              {flags.map((flag) => (
                <span key={flag} className="rounded-md border border-amber-200 bg-amber-50 px-2 py-1 text-xs font-medium text-amber-800" title={flag}>
                  {flag}
                </span>
              ))}
            </div>
          </TechnicalGroup>
        ) : null}
        {extraEntries.length > 0 ? (
          <TechnicalGroup title="Campos complementares" className="xl:col-span-2">
            <CompactFieldGrid entries={extraEntries} />
          </TechnicalGroup>
        ) : null}
      </div>
    </div>
  );
}

function PublicationDetail({ detail }: { detail: AdminEventDetail }) {
  const publication = toRecord(detail.publication);
  const shown = new Set(['provider', 'status', 'provider_event_id', 'last_synced_at', 'last_attempted_at', 'job_id', 'job_type', 'error_code', 'retryable']);
  const extraEntries = scalarEntries(publication).filter(([key]) => !shown.has(key)).slice(0, 16);

  if (Object.keys(publication).length === 0) {
    return <p className="rounded-md border border-border bg-slate-50 p-4 text-sm text-slate-600">Nenhuma publicação relacionada.</p>;
  }

  return (
    <div className="grid gap-4 xl:grid-cols-2">
      <TechnicalGroup title="Publicação">
        <TechnicalField label="Provedor" fieldKey="provider" value={publication.provider} />
        <TechnicalField label="Status" value={publication.status} />
        <TechnicalField label="Evento no provedor" value={publication.provider_event_id} mono />
        <TechnicalField label="Última sincronização" value={publication.last_synced_at} />
      </TechnicalGroup>
      <TechnicalGroup title="Última tentativa">
        <TechnicalField label="Tentativa" value={publication.last_attempted_at} />
        <TechnicalField label="Trabalho" value={publication.job_type} />
        <TechnicalField label="ID do trabalho" value={publication.job_id} mono />
        <TechnicalField label="Permite nova tentativa" value={publication.retryable} />
      </TechnicalGroup>
      <TechnicalGroup title="Erro" className="xl:col-span-2">
        <TechnicalField label="Código" value={publication.error_code} />
        <TechnicalField label="Mensagem" value={publication.error_message} />
      </TechnicalGroup>
      {extraEntries.length > 0 ? (
        <TechnicalGroup title="Campos complementares" className="xl:col-span-2">
          <CompactFieldGrid entries={extraEntries} />
        </TechnicalGroup>
      ) : null}
      <div className="xl:col-span-2">
        <JsonPreview title="JSON completo da publicação" data={publication} defaultOpen layout="rows" />
      </div>
    </div>
  );
}
