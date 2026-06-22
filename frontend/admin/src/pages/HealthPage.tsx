import { useState, type ReactNode } from 'react';
import { Activity, AlertTriangle, CheckCircle2, Clock3, Database, HardDrive, RefreshCw, Server, Settings2, Workflow } from 'lucide-react';
import { useQuery } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { Dialog } from '../shared/components/Dialog';
import { JsonPreview } from '../shared/components/JsonPreview';
import { PageHeader } from '../shared/components/PageHeader';
import { StatusBadge } from '../shared/components/StatusBadge';
import { ErrorState, LoadingState } from '../shared/components/States';
import { Button } from '../shared/components/ui/Button';
import { Card } from '../shared/components/ui/Card';
import { adminDisplayTimeZone, formatOperationalDateTime } from '../shared/formatters/dateTime';
import type { AdminHealthCheck } from '../types/admin';

type Tone = 'neutral' | 'success' | 'warning' | 'danger';

export function HealthPage() {
  const [selectedCheck, setSelectedCheck] = useState<AdminHealthCheck | null>(null);
  const health = useQuery({
    queryKey: ['admin-health'],
    queryFn: adminApi.health,
    staleTime: 15000,
  });
  const checks = health.data?.checks ?? [];
  const healthyChecks = checks.filter(isHealthy).length;
  const degradedChecks = checks.filter((check) => !isHealthy(check)).length;
  const configuredChecks = checks.filter((check) => check.status === 'configured').length;

  return (
    <>
      <PageHeader title="Saúde da plataforma" description="Estado local da Admin API e suas dependências, sem chamadas ao Microsoft Graph em tempo real." />

      <div className="space-y-4">
        <div className="flex justify-end">
          <Button type="button" variant="secondary" disabled={health.isFetching} onClick={() => void health.refetch()}>
            <RefreshCw className={health.isFetching ? 'h-4 w-4 animate-spin' : 'h-4 w-4'} />
            {health.isFetching ? 'Verificando...' : 'Verificar agora'}
          </Button>
        </div>

        {health.isLoading ? <LoadingState label="Verificando saúde da plataforma..." /> : null}
        {health.isError ? <ErrorState message={health.error.message} /> : null}

        {health.data ? (
          <>
            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
              <SummaryCard icon={Activity} title="Estado geral" value={formatStatus(health.data.status)} description={`${checks.length} componentes verificados`} tone={health.data.status === 'ok' ? 'success' : 'danger'} />
              <SummaryCard icon={CheckCircle2} title="Saudáveis" value={healthyChecks} description="Componentes operacionais ou configurados" tone="success" />
              <SummaryCard icon={AlertTriangle} title="Com atenção" value={degradedChecks} description="Componentes indisponíveis ou não configurados" tone={degradedChecks > 0 ? 'danger' : 'success'} />
              <SummaryCard icon={Settings2} title="Configurados" value={configuredChecks} description="Integrações validadas somente por configuração" />
            </div>

            <EnvironmentSummary
              environment={health.data.environment}
              version={health.data.version}
              serverTime={health.data.server_time}
              serverTimeUtc={health.data.server_time_utc}
              applicationTimezone={health.data.application_timezone}
              displayTimezone={health.data.display_timezone}
            />

            <section>
              <div className="mb-3">
                <h2 className="text-base font-semibold text-ink">Dependências do microserviço</h2>
                <p className="mt-1 text-sm text-slate-600">Leitura direta dos componentes essenciais para a operação da plataforma.</p>
              </div>
              <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                {checks.map((check) => (
                  <HealthCheckCard key={check.name} check={check} onOpen={() => setSelectedCheck(check)} />
                ))}
              </div>
            </section>
          </>
        ) : null}
      </div>

      {selectedCheck ? <CheckDetails check={selectedCheck} checkedAt={health.data?.server_time} onClose={() => setSelectedCheck(null)} /> : null}
    </>
  );
}

function HealthCheckCard({ check, onOpen }: { check: AdminHealthCheck; onOpen: () => void }) {
  const Icon = checkIcon(check.name);
  const healthy = isHealthy(check);

  return (
    <button
      type="button"
      className={`min-h-48 rounded-lg border bg-white p-4 text-left transition-colors hover:bg-slate-50 ${healthy ? 'border-border' : 'border-amber-300'}`}
      onClick={onOpen}
    >
      <div className="flex items-start justify-between gap-3">
        <span className={`inline-flex h-10 w-10 items-center justify-center rounded-md border ${healthy ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-amber-200 bg-amber-50 text-amber-800'}`}>
          <Icon className="h-5 w-5" aria-hidden="true" />
        </span>
        <StatusBadge value={check.status} />
      </div>
      <h3 className="mt-4 font-semibold text-ink">{formatCheckName(check.name)}</h3>
      <p className="mt-1 text-sm text-slate-500">{checkDescription(check.name)}</p>
      <p className={`mt-4 line-clamp-2 text-sm ${healthy ? 'text-slate-600' : 'font-medium text-amber-800'}`}>{detailSummary(check.details)}</p>
    </button>
  );
}

function EnvironmentSummary({
  environment,
  version,
  serverTime,
  serverTimeUtc,
  applicationTimezone,
  displayTimezone,
}: {
  environment: string;
  version: string;
  serverTime: string;
  serverTimeUtc?: string;
  applicationTimezone?: string;
  displayTimezone?: string;
}) {
  return (
    <Card>
      <div className="flex items-start gap-3">
        <span className="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-md border border-border bg-slate-50 text-slate-600">
          <Clock3 className="h-5 w-5" aria-hidden="true" />
        </span>
        <div className="grid min-w-0 flex-1 gap-4 sm:grid-cols-2 xl:grid-cols-5">
          <DetailField label="Ambiente" value={environment} />
          <DetailField label="Serviço" value={version} />
          <DetailField label="Horário exibido" value={formatDate(serverTime)} />
          <DetailField label="Timezone aplicação" value={applicationTimezone ?? '-'} />
          <DetailField label="Timezone exibição" value={displayTimezone ?? adminDisplayTimeZone} />
        </div>
      </div>
      {serverTimeUtc ? <p className="mt-3 break-words font-mono text-xs text-slate-500">UTC: {serverTimeUtc}</p> : null}
    </Card>
  );
}

function CheckDetails({ check, checkedAt, onClose }: { check: AdminHealthCheck; checkedAt?: string; onClose: () => void }) {
  return (
    <Dialog title={formatCheckName(check.name)} description={<p className="pt-2">{checkDescription(check.name)}</p>} onClose={onClose}>
      <div className="space-y-4">
        <div className="flex flex-wrap gap-2">
          <StatusBadge value={check.status} />
          <span className="rounded-md border border-border bg-slate-50 px-2 py-1 text-xs text-slate-600">{formatDate(checkedAt)}</span>
        </div>
        <Card className={isHealthy(check) ? 'border-emerald-200 bg-emerald-50 text-sm text-emerald-800' : 'border-amber-200 bg-amber-50 text-sm text-amber-900'}>
          <p className="font-semibold">{isHealthy(check) ? 'Componente saudável' : 'Componente requer atenção'}</p>
          <p className="mt-1">{isHealthy(check) ? 'Nenhuma ação operacional é necessária neste momento.' : recommendedAction(check)}</p>
        </Card>
        <JsonPreview title="Detalhes técnicos" data={check.details} defaultOpen layout="rows" />
      </div>
    </Dialog>
  );
}

function SummaryCard({ description, icon: Icon, title, tone = 'neutral', value }: { description: string; icon: typeof Activity; title: string; tone?: Tone; value: unknown }) {
  const toneClass = {
    neutral: 'border-border bg-surface text-slate-600',
    success: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    warning: 'border-amber-200 bg-amber-50 text-amber-800',
    danger: 'border-red-200 bg-red-50 text-red-700',
  }[tone];

  return (
    <Card className="h-full">
      <div className="flex items-start justify-between gap-3">
        <div><p className="text-sm font-medium text-slate-600">{title}</p><p className="mt-2 break-words text-3xl font-semibold text-ink">{String(value ?? 0)}</p></div>
        <span className={`inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-md border ${toneClass}`}><Icon className="h-5 w-5" aria-hidden="true" /></span>
      </div>
      <p className="mt-3 text-sm text-slate-500">{description}</p>
    </Card>
  );
}

function DetailField({ label, value }: { label: string; value: ReactNode }) {
  return <div className="min-w-0"><p className="text-xs font-semibold uppercase tracking-wide text-slate-500">{label}</p><div className="mt-1 break-words text-sm font-medium text-ink">{value}</div></div>;
}

function isHealthy(check: AdminHealthCheck): boolean {
  return ['ok', 'configured'].includes(check.status);
}

function checkIcon(name: string) {
  const icons: Record<string, typeof Activity> = {
    api: Server,
    database: Database,
    queue: Workflow,
    cache: HardDrive,
    graph_connectivity: Settings2,
  };
  return icons[name] ?? Activity;
}

function formatCheckName(value: string): string {
  const labels: Record<string, string> = {
    api: 'Admin API',
    database: 'Banco de dados',
    queue: 'Fila de processamento',
    cache: 'Cache',
    graph_connectivity: 'Microsoft Graph',
  };
  return labels[value] ?? value.replace(/_/g, ' ');
}

function checkDescription(value: string): string {
  const descriptions: Record<string, string> = {
    api: 'Disponibilidade da API administrativa.',
    database: 'Conectividade com a persistência principal.',
    queue: 'Driver configurado para trabalhos assíncronos.',
    cache: 'Leitura e escrita no armazenamento de cache.',
    graph_connectivity: 'Presença da configuração Graph, sem chamada externa ao provider.',
  };
  return descriptions[value] ?? 'Verificação local da plataforma.';
}

function recommendedAction(check: AdminHealthCheck): string {
  if (check.status === 'not_configured') return 'Revise a configuração necessária para este componente.';
  if (check.status === 'down') return 'Verifique o serviço, sua conectividade e os logs operacionais.';
  return 'Revise os detalhes técnicos deste componente.';
}

function detailSummary(details: Record<string, unknown>): string {
  const entries = Object.entries(details);
  if (entries.length === 0) return 'Sem detalhes adicionais.';
  return entries.map(([key, value]) => `${formatDetailLabel(key)}: ${formatDetailValue(value)}`).join(' · ');
}

function formatDetailLabel(value: string): string {
  const labels: Record<string, string> = {
    message: 'Mensagem',
    connection: 'Conexão',
    store: 'Armazenamento',
    error: 'Erro',
  };
  return labels[value] ?? value.replace(/_/g, ' ');
}

function formatDetailValue(value: unknown): string {
  if (value === null || value === undefined || value === '') return '-';
  if (typeof value === 'object') return JSON.stringify(value);
  return String(value);
}

function formatStatus(value: string): string {
  const labels: Record<string, string> = {
    ok: 'Operacional',
    degraded: 'Degradado',
    configured: 'Configurado',
    not_configured: 'Não configurado',
    down: 'Indisponível',
  };
  return labels[value] ?? value;
}

function formatDate(value: unknown): string {
  return formatOperationalDateTime(value, { variant: 'full' });
}
