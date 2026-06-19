import { Link } from 'react-router-dom';
import { DataTable } from '../../shared/components/DataTable';
import { StatusBadge } from '../../shared/components/StatusBadge';
import { Button } from '../../shared/components/ui/Button';
import {
  formatReconciliationDate,
  formatReconciliationJobType,
  translateAction,
} from './reconciliationFormatters';
import { TruncatedText } from './TruncatedText';
import type { AdminReconciliationFinding } from '../../types/admin';

type ReconciliationTableProps = {
  items: AdminReconciliationFinding[];
  pending: boolean;
  onAction: (id: string, type: 'run' | 'ignore') => void;
};

export function ReconciliationTable({ items, onAction, pending }: ReconciliationTableProps) {
  return (
    <DataTable
      items={items}
      emptyMessage="Nenhum aviso de reconciliação encontrado."
      columns={[
        {
          key: 'finding',
          header: 'Aviso',
          sortValue: (item) => `${item.severity ?? ''} ${item.finding_code ?? ''}`,
          render: (item) => (
            <div className="min-w-[220px] space-y-2">
              <div className="flex flex-wrap items-center gap-2">
                <StatusBadge value={item.severity} />
                <StatusBadge value={item.status ?? 'open'} />
              </div>
              {item.id ? (
                <Link className="block max-w-[320px] truncate font-semibold text-accent hover:underline" title={item.finding_code} to={`/admin/reconciliation/${item.id}`}>
                  {item.finding_code}
                </Link>
              ) : (
                <TruncatedText value={item.finding_code} className="max-w-[320px] font-semibold text-ink" />
              )}
              <TruncatedText value={item.message} className="max-w-[360px] text-sm text-slate-600" />
            </div>
          ),
        },
        {
          key: 'context',
          header: 'Evento e conta',
          sortValue: (item) => String(item.owner_email ?? item.account?.owner_email ?? item.calendar_event_id ?? ''),
          render: (item) => (
            <div className="min-w-[240px] space-y-1">
              <TruncatedText value={item.owner_email ?? item.account?.owner_email ?? '-'} className="max-w-[280px] font-semibold text-ink" />
              {item.calendar_event_id ? (
                <Link className="block max-w-[280px] truncate font-mono text-xs text-accent hover:underline" title={item.calendar_event_id} to={`/admin/events/${item.calendar_event_id}`}>
                  {item.calendar_event_id}
                </Link>
              ) : (
                <span className="text-xs text-slate-500">Sem evento vinculado</span>
              )}
            </div>
          ),
        },
        {
          key: 'diagnosis',
          header: 'Diagnóstico',
          sortValue: (item) => translateAction(item.recommended_action),
          render: (item) => (
            <div className="min-w-[220px] space-y-1">
              <p className="font-semibold text-ink">{translateAction(item.recommended_action)}</p>
              <p className="text-xs text-slate-500">{item.safe_to_run ? 'Ação segura disponível' : 'Requer validação manual'}</p>
            </div>
          ),
        },
        {
          key: 'job',
          header: 'Último job',
          sortValue: (item) => String(item.latest_job?.status ?? item.latest_job?.id ?? ''),
          render: (item) => <LatestJob job={item.latest_job} />,
        },
        {
          key: 'detected',
          header: 'Detectado',
          sortValue: (item) => String(item.detected_at ?? item.created_at ?? ''),
          render: (item) => formatReconciliationDate(item.detected_at ?? item.created_at),
        },
        {
          key: 'actions',
          header: 'Ações',
          sortable: false,
          render: (item) => <FindingActions finding={item} pending={pending} onAction={(type) => item.id && onAction(item.id, type)} />,
        },
      ]}
    />
  );
}

function LatestJob({ job }: { job?: Record<string, unknown> | null }) {
  const jobId = typeof job?.id === 'string' ? job.id : null;
  if (!jobId) {
    return <span className="text-sm text-slate-500">Sem job relacionado</span>;
  }
  const jobType = job?.job_type;
  const status = job?.status ?? '-';

  return (
    <div className="min-w-[160px] space-y-1">
      <Link className="block max-w-[220px] truncate font-semibold text-accent hover:underline" title={jobId} to={`/admin/jobs/${jobId}`}>
        {formatReconciliationJobType(jobType)}
      </Link>
      <StatusBadge value={status} />
    </div>
  );
}

function FindingActions({ finding, pending, onAction }: { finding: AdminReconciliationFinding; pending: boolean; onAction: (type: 'run' | 'ignore') => void }) {
  return (
    <div className="flex flex-wrap gap-2">
      {finding.safe_to_run ? (
        <Button className="h-8 px-2" type="button" disabled={pending} onClick={() => window.confirm('Executar ação segura deste aviso?') && onAction('run')}>
          Executar
        </Button>
      ) : null}
      {finding.status === 'open' || finding.status === undefined ? (
        <Button className="h-8 px-2" variant="secondary" type="button" disabled={pending} onClick={() => window.confirm('Ignorar este aviso?') && onAction('ignore')}>
          Ignorar
        </Button>
      ) : null}
    </div>
  );
}
