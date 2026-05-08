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
  const reconciliation = dashboard.data?.reconciliation;

  return (
    <>
      <PageHeader
        title="Painel operacional"
        description="Resumo operacional da plataforma Calendar para diagnóstico, suporte e acompanhamento de sincronizações."
      />

      {dashboard.isError ? (
        <Card className="text-sm text-danger">{dashboard.error.message}</Card>
      ) : (
        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
          <MetricCard title="Status geral" value={dashboard.data?.status === 'attention' ? 'Atenção' : dashboard.data?.status === 'operational' ? 'Operacional' : 'carregando'} />
          <MetricCard title="Eventos monitorados" value={metrics?.events_monitored ?? 0} />
          <MetricCard title="Jobs pendentes" value={metrics?.jobs_pending ?? 0} />
          <MetricCard title="Jobs com erro" value={metrics?.jobs_failed ?? 0} />
          <MetricCard title="Contas Graph" value={metrics?.graph_accounts ?? 0} />
          <MetricCard title="Última sincronização" value={metrics?.last_sync_at ?? 'sem registro'} />
          <MetricCard title="Findings abertos" value={reconciliation?.total_open ?? 0} />
          <MetricCard title="Findings críticos" value={reconciliation?.total_critical ?? 0} />
          <MetricCard title="Alertas abertos" value={reconciliation?.open_alerts ?? 0} />
          <MetricCard title="Scheduler reconciliação" value={reconciliation?.scheduler_enabled ? 'ativo' : 'inativo'} />
          <MetricCard title="Auto-repair" value={reconciliation?.auto_repair_enabled ? 'ativo' : 'inativo'} />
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
