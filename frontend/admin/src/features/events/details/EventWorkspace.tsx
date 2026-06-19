import { EventStatusBadge, SourceSystemBadge } from '../EventBadges';
import { StatusBadge } from '../../../shared/components/StatusBadge';
import type { AdminEventDetail } from '../../../types/admin';
import {
  failureSourceLabel,
  formatDate,
  formatEventType,
  organizationName,
} from './eventDetailsFormatters';
import {
  CompactRecord,
  HelpTip,
  InfoField,
  InlineInfo,
  PanelHeader,
  TruncatedValue,
} from './EventDetailPrimitives';
import { TechnicalDataPanel } from './EventTechnicalDataPanel';

export function EventWorkspace({ detail }: { detail: AdminEventDetail }) {
  return (
    <div className="grid gap-5 xl:grid-cols-[minmax(0,1fr)_340px]">
      <main className="min-w-0 space-y-5">
        <CoreEventPanel detail={detail} />
        <TechnicalDataPanel detail={detail} />
      </main>

      <aside className="min-w-0 space-y-5">
        <OperationalHealthPanel detail={detail} />
        <CompactRecord title="Último trabalho" data={detail.latest_sync_job} empty="Nenhum trabalho relacionado." />
        <CompactRecord title="Último erro" data={detail.latest_integration_error} empty="Nenhum erro relacionado." />
        <CompactRecord title="Última auditoria" data={detail.latest_audit_log} empty="Nenhuma auditoria relacionada." />
      </aside>
    </div>
  );
}

function CoreEventPanel({ detail }: { detail: AdminEventDetail }) {
  const event = detail.event;

  return (
    <section className="overflow-hidden rounded-lg border border-border bg-surface shadow-sm">
      <PanelHeader title="Informações do evento" description="Resumo funcional para suporte e operação." />
      <div className="grid gap-0 divide-y divide-border lg:grid-cols-[minmax(0,1fr)_360px] lg:divide-x lg:divide-y-0">
        <div className="min-w-0 p-4">
          <dl className="grid gap-4 sm:grid-cols-2">
            <InfoField label="Título" value={String(event.title ?? '-')} wide />
            <InfoField label="Responsável" value={String(event.owner_email ?? 'sem owner')} />
            <InfoField label="Tipo" value={formatEventType(String(event.event_type ?? ''))} />
            <InfoField label="Início" value={formatDate(event.starts_at)} />
            <InfoField label="Fim" value={formatDate(event.ends_at)} />
            <InfoField label="Fuso horário" value={String(event.timezone ?? 'sem fuso horário')} />
            <InfoField label="Excluído em" value={formatDate(event.deleted_at)} />
          </dl>
        </div>

        <EventContextPanel detail={detail} />
      </div>
    </section>
  );
}

function EventContextPanel({ detail }: { detail: AdminEventDetail }) {
  const event = detail.event;

  return (
    <div className="min-w-0 bg-slate-50/70 p-4">
      <div className="space-y-4">
        <div className="rounded-md border border-border bg-surface p-3">
          <div className="flex min-w-0 items-start justify-between gap-3">
            <div className="min-w-0">
              <div className="flex items-center gap-1.5">
                <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">Origem da publicação</p>
                <HelpTip text="Sistema que originou ou atualizou este evento no modelo local. Ajuda a separar eventos vindos do Graph, Calendar Global, Home Office e outras integrações." />
              </div>
              <div className="mt-2">
                <SourceSystemBadge value={String(event.source_system ?? '')} />
              </div>
            </div>
            <div className="min-w-0 text-right">
              <div className="flex items-center justify-end gap-1.5">
                <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">Status local</p>
                <HelpTip text="Estado atual do evento no banco local. Indica se o registro está ativo, removido, arquivado ou em outro estado funcional." />
              </div>
              <div className="mt-2">
                <EventStatusBadge value={String(event.status ?? '')} />
              </div>
            </div>
          </div>
        </div>

        <div className="rounded-md border border-border bg-surface p-3">
          <div className="mb-3 flex items-center gap-1.5">
            <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">Organização</p>
            <HelpTip text="Snapshot organizacional associado à conta do evento. Usado para filtros administrativos e leitura por equipe/setor." />
          </div>
          <dl className="space-y-3">
            <InlineInfo label="Equipe" value={organizationName(event.team_name, 'sem equipe')} />
            <InlineInfo label="Setor" value={organizationName(event.sector_name, 'sem setor')} />
          </dl>
        </div>
      </div>
    </div>
  );
}

function OperationalHealthPanel({ detail }: { detail: AdminEventDetail }) {
  return (
    <section className="overflow-hidden rounded-lg border border-border bg-surface shadow-sm">
      <PanelHeader title="Saúde operacional" description="Leitura rápida do estado do evento." />
      <div className="space-y-3 p-4 text-sm">
        <HealthRow
          label="Link Graph ativo"
          value={detail.summary.has_active_graph_link}
          help="Confirma se o evento local possui vínculo ativo com um evento no Microsoft Graph."
        />
        <HealthRow
          label="Operação pendente"
          value={detail.summary.has_pending_operation}
          toneWhenTrue="pending"
          help="Mostra se existe trabalho ou operação assíncrona ainda aguardando processamento ou conclusão."
        />
        <HealthRow
          label="Falha operacional ativa"
          value={detail.summary.has_failed_operation}
          toneWhenTrue="failed"
          help="Sinaliza uma falha ainda ativa relacionada à publicação, sincronização ou reprocessamento do evento."
        />
        <HealthRow
          label="Sync da conta falhou"
          value={Boolean(detail.summary.account_sync_failed)}
          toneWhenTrue="failed"
          help="Indica se a conta Outlook responsável pelo evento está com falha de sincronização que pode afetar esse registro."
        />
        <HealthInfo
          label="Última sincronização Graph"
          value={formatDate(detail.event_link?.last_synced_at)}
          help="Última sincronização conhecida do vínculo deste evento com o Microsoft Graph."
        />
        {detail.summary.account_sync_error_code ? (
          <div className="min-w-0 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-red-700">
            <TruncatedValue value={detail.summary.account_sync_error_code} />
          </div>
        ) : null}
      </div>
      {detail.summary.has_residual_failure ? <FailureHistory detail={detail} /> : null}
    </section>
  );
}

function HealthRow({ label, value, help, toneWhenTrue = 'active' }: { label: string; value: boolean; help: string; toneWhenTrue?: string }) {
  return (
    <div className="flex min-w-0 items-center justify-between gap-3">
      <div className="flex min-w-0 items-center gap-1.5">
        <TruncatedValue value={label} className="text-slate-600" />
        <HelpTip text={help} />
      </div>
      <StatusBadge value={value ? toneWhenTrue : 'not_applicable'} />
    </div>
  );
}

function HealthInfo({ label, value, help }: { label: string; value: string; help: string }) {
  return (
    <div className="flex min-w-0 items-center justify-between gap-3">
      <div className="flex min-w-0 items-center gap-1.5">
        <TruncatedValue value={label} className="text-slate-600" />
        <HelpTip text={help} />
      </div>
      <TruncatedValue value={value} className="max-w-[150px] text-right font-medium text-ink" />
    </div>
  );
}

function FailureHistory({ detail }: { detail: AdminEventDetail }) {
  return (
    <div className="border-t border-border bg-amber-50/60 p-4">
      <div className="flex items-start justify-between gap-3">
        <div className="min-w-0">
          <div className="flex items-center gap-1.5">
            <p className="text-xs font-semibold uppercase tracking-wide text-amber-800">Histórico de falha</p>
            <HelpTip text="Erro antigo mantido para auditoria. Como houve sucesso posterior, ele não representa falha ativa do evento." />
          </div>
          <TruncatedValue
            value={detail.summary.failure_code ? `${failureSourceLabel(detail)}: ${detail.summary.failure_code}` : failureSourceLabel(detail)}
            className="mt-1 text-sm text-amber-900"
          />
        </div>
        <StatusBadge value="warning" />
      </div>
    </div>
  );
}
