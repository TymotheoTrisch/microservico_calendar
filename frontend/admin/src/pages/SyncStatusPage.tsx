import { useQuery } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { DataTable } from '../shared/components/DataTable';
import { JsonPreview } from '../shared/components/JsonPreview';
import { PageHeader } from '../shared/components/PageHeader';
import { ErrorState, LoadingState } from '../shared/components/States';
import { StatusBadge } from '../shared/components/StatusBadge';
import { Card } from '../shared/components/ui/Card';
import { formatOperationalDateTime } from '../shared/formatters/dateTime';

export function SyncStatusPage() {
  const query = useQuery({ queryKey: ['admin-sync-status'], queryFn: adminApi.syncStatus });

  return (
    <>
      <PageHeader title="Status de sincronização" description="Visão local dos jobs, contas e falhas reprocessáveis sem chamada ao Microsoft Graph." />
      {query.isLoading ? <LoadingState label="Carregando status de sincronização..." /> : null}
      {query.isError ? <ErrorState message={query.error.message} /> : null}
      {query.data ? (
        <div className="space-y-4">
          <div className="grid gap-4 md:grid-cols-3">
            <Metric title="Jobs pendentes" value={query.data.pending_jobs} />
            <Metric title="Jobs com falha" value={query.data.failed_jobs} />
            <Metric title="Contas exibidas" value={Array.isArray(query.data.account_statuses) ? query.data.account_statuses.length : 0} />
          </div>
          <LatestJob job={query.data.last_job as Record<string, unknown> | null | undefined} />
          <DataTable
            items={Array.isArray(query.data.account_statuses) ? query.data.account_statuses as Array<Record<string, unknown>> : []}
            emptyMessage="Nenhuma conta de calendário encontrada no escopo."
            columns={[
              { key: 'owner', header: 'Conta', render: (item) => <div><p className="font-medium text-ink">{String(item.owner_email ?? '-')}</p><p className="text-xs text-slate-500">{String(item.provider ?? 'microsoft_graph')}</p></div> },
              { key: 'last_sync', header: 'Último sync válido', render: (item) => formatDate(item.last_successful_sync_at ?? item.last_synced_at) },
              { key: 'checkpoint', header: 'Checkpoint', render: (item) => <div className="space-y-1"><StatusBadge value={item.checkpoint_status ?? (checkpoint(item)?.checkpoint_status ?? 'unknown')} />{item.requires_resync ? <p className="text-xs font-medium text-amber-700">requer resync</p> : null}</div> },
              { key: 'job', header: 'Último job', render: (item) => <StatusBadge value={item.latest_job && typeof item.latest_job === 'object' ? (item.latest_job as Record<string, unknown>).status : item.last_job_status} /> },
              { key: 'error', header: 'Última falha', render: (item) => <div><p>{String(item.last_sync_error_code ?? item.last_job_error_code ?? '-')}</p><p className="text-xs text-slate-500">{formatDate(item.last_failed_sync_at)}</p></div> },
              { key: 'org', header: 'Organização', render: (item) => <div className="text-xs text-slate-600"><p>{String(item.team_code ?? '-')}</p><p>{String(item.sector_code ?? '-')}</p></div> },
            ]}
          />
          <JsonPreview title="Ver payload técnico" data={query.data} />
        </div>
      ) : null}
    </>
  );
}

function LatestJob({ job }: { job?: Record<string, unknown> | null }) {
  if (!job) {
    return <Card className="text-sm text-slate-600">Nenhum job recente encontrado.</Card>;
  }

  return (
    <Card className="grid gap-3 md:grid-cols-4">
      <Metric title="Job mais recente" value={job.id} />
      <Metric title="Tipo" value={job.job_type} />
      <div>
        <p className="text-sm text-slate-600">Status</p>
        <div className="mt-2"><StatusBadge value={job.status} /></div>
      </div>
      <Metric title="Atualizado em" value={formatDate(job.updated_at)} />
    </Card>
  );
}

function Metric({ title, value }: { title: string; value: unknown }) {
  return (
    <Card>
      <p className="text-sm text-slate-600">{title}</p>
      <p className="mt-2 text-2xl font-semibold text-ink">{String(value ?? 0)}</p>
    </Card>
  );
}

function formatDate(value: unknown): string {
  return formatOperationalDateTime(value);
}

function checkpoint(item: Record<string, unknown>): Record<string, unknown> | null {
  return item.checkpoint && typeof item.checkpoint === 'object' ? item.checkpoint as Record<string, unknown> : null;
}
