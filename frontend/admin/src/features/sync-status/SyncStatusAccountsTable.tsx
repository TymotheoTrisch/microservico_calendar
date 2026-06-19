import { DataTable } from '../../shared/components/DataTable';
import { StatusBadge } from '../../shared/components/StatusBadge';
import {
  checkpoint,
  checkpointStatus,
  errorCode,
  errorMessage,
  errorSummary,
  formatJobType,
  formatSource,
  formatSyncDate,
  hasHistoricalFailure,
  hasSyncAttention,
  lastSuccessfulSync,
  latestJob,
  organizationName,
  text,
} from './syncStatusFormatters';
import type { SyncRecord } from './syncStatusTypes';

type SyncStatusAccountsTableProps = {
  accounts: SyncRecord[];
  onOpenErrors: () => void;
};

export function SyncStatusAccountsTable({ accounts, onOpenErrors }: SyncStatusAccountsTableProps) {
  return (
    <DataTable
      items={accounts}
      emptyMessage="Nenhuma conta encontrada para os filtros atuais."
      rowKey={(item, index) => text(item.id) || text(item.owner_email) || String(index)}
      columns={[
        {
          key: 'owner',
          header: 'Conta Outlook',
          sortValue: (item) => text(item.owner_email),
          render: (item) => (
            <div className="min-w-56">
              <p className="truncate font-medium text-ink" title={text(item.owner_email)}>{text(item.owner_email) || '-'}</p>
              <p className="mt-1 text-xs text-slate-500">Conta geral da plataforma · {formatSource(item.provider)}</p>
            </div>
          ),
        },
        {
          key: 'organization',
          header: 'Organização',
          sortValue: (item) => organizationName(item, 'team'),
          render: (item) => (
            <div className="min-w-48 text-sm">
              <p className="font-medium text-ink">{organizationName(item, 'team')}</p>
              <p className="text-xs text-slate-500">{organizationName(item, 'sector')}</p>
              <div className="mt-1"><StatusBadge value={item.organization_resolution_status} /></div>
            </div>
          ),
        },
        {
          key: 'last_sync',
          header: 'Último sync',
          sortValue: (item) => text(lastSuccessfulSync(item)),
          render: (item) => (
            <div className="min-w-44 text-sm">
              <p className="font-medium text-ink">{formatSyncDate(lastSuccessfulSync(item))}</p>
              <p className="mt-1 text-xs text-slate-500">Falha: {formatSyncDate(item.last_failed_sync_at)}</p>
              {item.sync_mode ? <p className="mt-1 text-xs text-slate-500">Modo: {text(item.sync_mode)}</p> : null}
            </div>
          ),
        },
        {
          key: 'checkpoint',
          header: 'Checkpoint',
          sortValue: (item) => checkpointStatus(item),
          render: (item) => (
            <div className="min-w-40 space-y-1 text-xs text-slate-600">
              <StatusBadge value={checkpointStatus(item)} />
              {item.sync_enabled === false ? <p className="font-medium text-slate-500">Sync desativado</p> : null}
              {item.requires_resync === true ? <p className="font-medium text-amber-700">Requer resync</p> : null}
              {checkpoint(item)?.synced_at ? <p>Sync: {formatSyncDate(checkpoint(item)?.synced_at)}</p> : null}
            </div>
          ),
        },
        {
          key: 'job',
          header: 'Último trabalho',
          sortValue: (item) => text(latestJob(item)?.updated_at ?? latestJob(item)?.created_at),
          render: (item) => {
            const job = latestJob(item);

            return (
              <div className="min-w-48 space-y-1 text-xs text-slate-600">
                <StatusBadge value={job?.status ?? item.last_job_status} />
                <p className="font-medium text-ink">{formatJobType(job?.job_type)}</p>
                <p>{formatSyncDate(job?.updated_at ?? job?.created_at)}</p>
              </div>
            );
          },
        },
        {
          key: 'diagnostic',
          header: 'Diagnóstico',
          sortValue: (item) => errorSummary(item),
          render: (item) => (
            <div className="min-w-52">
              {hasSyncAttention(item) ? (
                <button type="button" className="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-left text-xs text-red-700 hover:bg-red-100" onClick={onOpenErrors}>
                  <span className="block font-semibold">{errorCode(item) || 'Atenção necessária'}</span>
                  <span className="mt-1 line-clamp-2 block">{errorMessage(item) || 'Conta com falha, checkpoint pendente ou resync obrigatório.'}</span>
                </button>
              ) : hasHistoricalFailure(item) ? (
                <button type="button" className="rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-left text-xs text-slate-600 hover:bg-slate-100" onClick={onOpenErrors}>
                  <span className="block font-semibold">{errorCode(item) || 'Erro histórico'}</span>
                  <span className="mt-1 line-clamp-2 block">{errorMessage(item) || 'Sync desativado; erro mantido apenas como histórico.'}</span>
                </button>
              ) : (
                <span className="text-sm text-slate-500">Sem erro atual</span>
              )}
            </div>
          ),
        },
      ]}
    />
  );
}
