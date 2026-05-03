import { useQuery } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { PageHeader } from '../shared/components/PageHeader';
import { Card } from '../shared/components/ui/Card';

export function DashboardPage() {
  const dashboard = useQuery({
    queryKey: ['admin-dashboard'],
    queryFn: adminApi.dashboard,
  });

  const metrics = dashboard.data?.metrics;

  return (
    <>
      <PageHeader
        title="Dashboard"
        description="Resumo operacional inicial da plataforma Calendar, preparado para evoluir para diagnostico e suporte."
      />

      {dashboard.isError ? (
        <Card className="text-sm text-danger">{dashboard.error.message}</Card>
      ) : (
        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
          <MetricCard title="Status geral" value={dashboard.data?.status ?? 'carregando'} />
          <MetricCard title="Eventos monitorados" value={metrics?.events_monitored ?? 0} />
          <MetricCard title="Jobs pendentes" value={metrics?.jobs_pending ?? 0} />
          <MetricCard title="Jobs com erro" value={metrics?.jobs_failed ?? 0} />
          <MetricCard title="Contas Graph" value={metrics?.graph_accounts ?? 0} />
          <MetricCard title="Ultima sincronizacao" value={metrics?.last_sync_at ?? 'sem registro'} />
        </div>
      )}
    </>
  );
}

function MetricCard({ title, value }: { title: string; value: string | number }) {
  return (
    <Card>
      <p className="text-sm font-medium text-slate-600">{title}</p>
      <p className="mt-2 break-words text-2xl font-semibold text-ink">{value}</p>
    </Card>
  );
}
