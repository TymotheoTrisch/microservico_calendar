import { Link } from 'react-router-dom';
import { DataTable } from '../../shared/components/DataTable';
import { StatusBadge } from '../../shared/components/StatusBadge';
import { Button } from '../../shared/components/ui/Button';
import {
  accountLabel,
  formatDate,
  formatJobType,
  formatSource,
  isAcknowledgedJob,
  isFailedJob,
  numberValue,
  text,
} from './jobFormatters';
import type { AccountOption, JobRecord } from './jobTypes';

type JobsTableProps = {
  acknowledgePending: boolean;
  acknowledgedJobId?: string;
  accountOptions: AccountOption[];
  items: JobRecord[];
  onAcknowledge: (jobId: string) => void;
  onReprocess: (jobId: string) => void;
  reprocessPending: boolean;
};

export function JobsTable({
  acknowledgePending,
  acknowledgedJobId,
  accountOptions,
  items,
  onAcknowledge,
  onReprocess,
  reprocessPending,
}: JobsTableProps) {
  return (
    <DataTable
      items={items}
      emptyMessage="Nenhum trabalho encontrado para os filtros atuais."
      rowKey={(item, index) => text(item.id) || String(index)}
      columns={[
        {
          key: 'job',
          header: 'Trabalho',
          sortValue: (item) => text(item.job_type),
          render: (item) => (
            <div className="min-w-64">
              <p className="font-semibold text-ink">{formatJobType(item.job_type)}</p>
              {item.id ? (
                <Link className="mt-1 block truncate font-mono text-xs font-medium text-accent hover:underline" title={text(item.id)} to={`/admin/jobs/${text(item.id)}`}>
                  {text(item.id)}
                </Link>
              ) : null}
            </div>
          ),
        },
        {
          key: 'status',
          header: 'Status',
          sortValue: (item) => text(item.status),
          render: (item) => <StatusBadge value={item.status} />,
        },
        {
          key: 'origin',
          header: 'Origem',
          sortValue: (item) => text(item.source_system),
          render: (item) => (
            <div className="min-w-40 text-sm">
              <p className="font-medium text-ink">{formatSource(item.source_system)}</p>
              <p className="text-xs text-slate-500">{formatSource(item.provider)}</p>
            </div>
          ),
        },
        {
          key: 'account',
          header: 'Conta Outlook',
          sortValue: (item) => accountLabel(item.calendar_account_id, accountOptions),
          render: (item) => (
            <div className="min-w-56 text-sm">
              <p className="truncate font-medium text-ink" title={accountLabel(item.calendar_account_id, accountOptions)}>
                {accountLabel(item.calendar_account_id, accountOptions)}
              </p>
              <p className="mt-1 truncate font-mono text-xs text-slate-500" title={text(item.calendar_account_id)}>{text(item.calendar_account_id) || '-'}</p>
            </div>
          ),
        },
        {
          key: 'progress',
          header: 'Processamento',
          sortValue: (item) => numberValue(item.processed_count),
          render: (item) => (
            <div className="min-w-36 text-sm">
              <p><span className="font-medium text-ink">{numberValue(item.processed_count)}</span> processados</p>
              <p className={numberValue(item.failed_count) > 0 ? 'font-medium text-red-700' : 'text-slate-500'}>{numberValue(item.failed_count)} falhas</p>
            </div>
          ),
        },
        {
          key: 'error',
          header: 'Erro',
          sortValue: (item) => text(item.error_code),
          render: (item) => (
            <div className="min-w-52 text-sm">
              <p className={item.error_code ? 'font-medium text-red-700' : 'text-slate-500'}>{text(item.error_code) || '-'}</p>
              {item.error_message ? <p className="mt-1 line-clamp-2 text-xs text-slate-500">{text(item.error_message)}</p> : null}
            </div>
          ),
        },
        {
          key: 'updated',
          header: 'Atualização',
          sortValue: (item) => text(item.updated_at),
          render: (item) => (
            <div className="min-w-40 text-sm">
              <p className="font-medium text-ink">{formatDate(item.updated_at)}</p>
              <p className="text-xs text-slate-500">Criado: {formatDate(item.created_at)}</p>
            </div>
          ),
        },
        {
          key: 'actions',
          header: 'Ações',
          sortable: false,
          render: (item) => {
            const jobId = text(item.id);
            const failed = isFailedJob(item);
            const isCurrentAcknowledgePending = acknowledgePending && acknowledgedJobId === jobId;
            const acknowledged = isAcknowledgedJob(item) || acknowledgedJobId === jobId;

            if (!failed || !jobId) {
              return <span className="text-sm text-slate-500">-</span>;
            }

            return (
              <div className="flex flex-wrap gap-2">
                <Button
                  className="h-8 px-2"
                  type="button"
                  onClick={() => {
                    if (window.confirm('Confirmar reprocessamento deste trabalho falho?')) {
                      onReprocess(jobId);
                    }
                  }}
                  disabled={reprocessPending}
                >
                  Reprocessar
                </Button>
                {acknowledged ? (
                  <Button className="h-8 px-2" type="button" variant="secondary" disabled>
                    Visto
                  </Button>
                ) : (
                  <Button
                    className="h-8 px-2"
                    type="button"
                    variant="secondary"
                    onClick={() => onAcknowledge(jobId)}
                    disabled={isCurrentAcknowledgePending}
                  >
                    {isCurrentAcknowledgePending ? 'Marcando...' : 'Visto'}
                  </Button>
                )}
              </div>
            );
          },
        },
      ]}
    />
  );
}
