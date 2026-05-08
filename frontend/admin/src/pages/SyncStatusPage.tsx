import { useQuery } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { JsonPreview } from '../shared/components/JsonPreview';
import { PageHeader } from '../shared/components/PageHeader';
import { ErrorState, LoadingState } from '../shared/components/States';
import { Card } from '../shared/components/ui/Card';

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
          <JsonPreview title="Status completo" data={query.data} defaultOpen />
        </div>
      ) : null}
    </>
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
