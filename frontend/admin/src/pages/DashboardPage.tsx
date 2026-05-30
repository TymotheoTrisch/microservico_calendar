import { useQuery } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { PageHeader } from '../shared/components/PageHeader';
import { Card } from '../shared/components/ui/Card';
import { formatOperationalDateTime } from '../shared/formatters/dateTime';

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
        <>
          <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <MetricCard title="Status geral" value={dashboard.data?.status === 'attention' ? 'Atenção' : dashboard.data?.status === 'operational' ? 'Operacional' : 'carregando'} />
            <MetricCard title="Eventos monitorados" value={metrics?.events_monitored ?? 0} />
            <MetricCard title="Jobs pendentes" value={metrics?.jobs_pending ?? 0} />
            <MetricCard title="Jobs com erro" value={metrics?.jobs_failed ?? 0} />
            <MetricCard title="Contas Graph" value={metrics?.graph_accounts ?? 0} />
            <MetricCard title="Última sincronização" value={metrics?.last_sync_at ? formatOperationalDateTime(metrics.last_sync_at) : 'sem registro'} />
            <MetricCard title="Findings abertos" value={reconciliation?.total_open ?? 0} />
            <MetricCard title="Findings críticos" value={reconciliation?.total_critical ?? 0} />
            <MetricCard title="Alertas abertos" value={reconciliation?.open_alerts ?? 0} />
            <MetricCard title="Scheduler reconciliação" value={reconciliation?.scheduler_enabled ? 'ativo' : 'inativo por configuração'} />
            <MetricCard title="Auto-repair" value={reconciliation?.auto_repair_enabled ? 'ativo' : 'inativo por configuração'} />
          </div>
          <Card className="mt-4">
            <div className="grid gap-3 md:grid-cols-2">
              <div>
                <p className="text-sm font-semibold text-ink">Scheduler reconciliação</p>
                <p className="mt-1 text-sm text-slate-600">
                  {reconciliation?.scheduler_enabled ? `Ativo a cada ${reconciliation.scheduler_interval_minutes ?? 15} minuto(s).` : 'Inativo por configuração.'}
                </p>
              </div>
              <div>
                <p className="text-sm font-semibold text-ink">Auto-repair</p>
                <p className="mt-1 text-sm text-slate-600">
                  {reconciliation?.auto_repair_enabled ? 'Ativo somente para ações seguras conforme policy.' : 'Inativo por configuração; não recria Graph nem apaga dados.'}
                </p>
              </div>
            </div>
          </Card>
          {dashboard.data?.status === 'attention' ? (
            <Card className="mt-4 border-amber-200 bg-amber-50">
              <p className="text-sm font-semibold text-amber-900">Motivos do status Atenção</p>
              <ul className="mt-2 space-y-1 text-sm text-amber-900">
                {(dashboard.data.status_reasons ?? []).map((reason) => (
                  <li key={reason.code}>{reason.message}</li>
                ))}
              </ul>
            </Card>
          ) : null}
        </>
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
