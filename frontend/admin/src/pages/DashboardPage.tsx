import { useMemo, useState, type ReactNode } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { CalendarDays, CircleAlert, Clock3, Cloud, RefreshCw, ScanSearch, ShieldCheck } from 'lucide-react';
import { adminApi } from '../api/adminApi';
import { Dialog } from '../shared/components/Dialog';
import { PageHeader } from '../shared/components/PageHeader';
import { StatusBadge } from '../shared/components/StatusBadge';
import { ErrorState, LoadingState } from '../shared/components/States';
import { Button } from '../shared/components/ui/Button';
import { Card } from '../shared/components/ui/Card';
import { formatOperationalDateTime } from '../shared/formatters/dateTime';

type SyncRecord = Record<string, unknown>;

export function DashboardPage() {
  const [attentionOpen, setAttentionOpen] = useState(false);
  const dashboard = useQuery({
    queryKey: ['admin-dashboard'],
    queryFn: adminApi.dashboard,
  });
  const attentionDetails = useQuery({
    queryKey: ['admin-sync-status', 'dashboard-attention'],
    queryFn: adminApi.syncStatus,
    enabled: attentionOpen,
    staleTime: 15000,
  });

  const metrics = dashboard.data?.metrics;
  const reconciliation = dashboard.data?.reconciliation;
  const failedJobsCount = metrics?.jobs_failed ?? 0;
  const statusPresentation = dashboardStatusPresentation(dashboard.data, failedJobsCount);
  const hasAttention = dashboard.data?.status === 'attention';
  const attentionReasons = dashboard.data?.status_reasons ?? [];
  const accountsWithAttention = useMemo(
    () => accountStatuses(attentionDetails.data).filter(hasSyncAttention),
    [attentionDetails.data],
  );
  const failedJobs = useMemo(() => reprocessableJobs(attentionDetails.data), [attentionDetails.data]);

  return (
    <>
      <PageHeader title="Workspace de calendário" description="Operação diária, sincronização e administração em uma visão unificada." />

      {dashboard.isLoading ? <LoadingState label="Carregando resumo operacional..." /> : null}
      {dashboard.isError ? (
        <Card className="space-y-3 text-sm text-danger">
          <p>{dashboard.error.message}</p>
          <Button type="button" variant="secondary" onClick={() => void dashboard.refetch()}>
            <RefreshCw className="h-4 w-4" />
            Tentar novamente
          </Button>
        </Card>
      ) : (
        dashboard.data ? <>
          <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_360px]">
            <section className="overflow-hidden rounded-2xl border border-slate-200 bg-white">
              <div className="border-b border-slate-200 px-5 py-4">
                <p className="text-xs font-semibold uppercase tracking-wide text-accent">Resumo operacional</p>
                <h2 className="mt-1 text-xl font-semibold text-ink">Plataforma de calendário</h2>
                <p className="mt-1 text-sm text-slate-500">Indicadores persistidos da operação atual.</p>
              </div>
              <div className="grid gap-px bg-slate-200 sm:grid-cols-2 xl:grid-cols-3">
                <MetricCard icon={<CalendarDays />} title="Eventos monitorados" value={metrics?.events_monitored ?? 0} />
                <MetricCard icon={<Cloud />} title="Contas Outlook" value={metrics?.graph_accounts ?? 0} />
                <MetricCard icon={<RefreshCw />} title="Jobs pendentes" value={metrics?.jobs_pending ?? 0} tone={metricTone(metrics?.jobs_pending ?? 0)} />
                <MetricCard
                  icon={<CircleAlert />}
                  title="Jobs com erro"
                  value={failedJobsCount}
                  tone={metricTone(failedJobsCount)}
                  status={<DashboardStatusBadge label={statusPresentation.label} tone={statusPresentation.tone} />}
                  onClick={hasAttention ? () => setAttentionOpen(true) : undefined}
                />
                <MetricCard icon={<ScanSearch />} title="Findings abertos" value={reconciliation?.total_open ?? 0} tone={metricTone(reconciliation?.total_open ?? 0)} />
                <MetricCard icon={<ShieldCheck />} title="Findings críticos" value={reconciliation?.total_critical ?? 0} tone={metricTone(reconciliation?.total_critical ?? 0)} />
              </div>
            </section>
            <section className="rounded-2xl border border-slate-200 bg-white p-5">
              <p className="text-xs font-semibold uppercase tracking-wide text-accent">Última sincronização</p>
              <div className="mt-5 flex items-start gap-3">
                <div className="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-teal-50 text-accent">
                  <Clock3 className="h-5 w-5" aria-hidden="true" />
                </div>
                <div>
                  <p className="text-2xl font-semibold text-ink">{metrics?.last_sync_at ? formatOperationalDateTime(metrics.last_sync_at) : 'Sem registro'}</p>
                  <p className="mt-2 text-sm text-slate-500">Último job de sincronização finalizado com timestamp persistido no banco local.</p>
                </div>
              </div>
            </section>
          </div>

          <Card className="mt-4">
            <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">Configuração operacional</p>
            <div className="mt-3 grid gap-3 md:grid-cols-4">
              <ConfigItem title="Reconciliação" value={reconciliation?.scheduler_enabled ? 'Ativa' : 'Inativa'} detail={reconciliation?.scheduler_enabled ? `A cada ${reconciliation.scheduler_interval_minutes ?? 15} min` : 'Desativada por ambiente'} />
              <ConfigItem title="Auto-repair" value={reconciliation?.auto_repair_enabled ? 'Ativo' : 'Inativo'} detail={reconciliation?.auto_repair_enabled ? 'Ações seguras habilitadas' : 'Não recria Graph nem apaga dados'} />
              <ConfigItem title="Alertas abertos" value={String(reconciliation?.open_alerts ?? 0)} detail="Achados de reconciliação pendentes" />
              {hasAttention ? (
                <button type="button" className={`w-full rounded-xl border px-4 py-3 text-left text-sm ${statusPresentation.reasonCardClass}`} onClick={() => setAttentionOpen(true)}>
                  <p className="font-semibold">Motivos do status Atenção</p>
                  <ul className="mt-2 space-y-1">
                    {attentionReasons.map((reason) => (
                      <li key={reason.code}>{reason.message}</li>
                    ))}
                  </ul>
                  <p className="mt-2 text-xs font-medium">Clique para ver onde ocorreu e quais erros foram retornados.</p>
                </button>
              ) : (
                <ConfigItem title="Status" value="Operacional" detail="Sem motivo de atenção atual." />
              )}
            </div>
          </Card>
        </> : null
      )}

      {attentionOpen ? (
        <AttentionDialog
          reasons={attentionReasons}
          failedJobs={failedJobs}
          accounts={accountsWithAttention}
          isLoading={attentionDetails.isLoading}
          error={attentionDetails.error instanceof Error ? attentionDetails.error.message : null}
          onClose={() => setAttentionOpen(false)}
        />
      ) : null}
    </>
  );
}

function MetricCard({
  title,
  value,
  icon,
  tone = 'default',
  status,
  onClick,
}: {
  title: string;
  value: string | number;
  icon: ReactNode;
  tone?: 'default' | 'success' | 'warning' | 'danger';
  status?: ReactNode;
  onClick?: () => void;
}) {
  const toneClass = {
    default: 'text-accent',
    success: 'text-emerald-600',
    warning: 'text-amber-700',
    danger: 'text-danger',
  }[tone];
  const content = (
    <>
      <div className="flex min-h-6 items-start justify-between gap-3">
        <div className={`${toneClass} [&>svg]:h-4 [&>svg]:w-4`}>{icon}</div>
        {status}
      </div>
      <p className="mt-4 text-xs font-medium text-slate-500">{title}</p>
      <p className="mt-1 break-words text-2xl font-semibold text-ink">{value}</p>
    </>
  );

  if (onClick) {
    return (
      <button type="button" className="relative bg-white p-4 text-left transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-accent" onClick={onClick}>
        {content}
      </button>
    );
  }

  return <div className="relative bg-white p-4">{content}</div>;
}

function ConfigItem({ title, value, detail }: { title: string; value: string; detail: string }) {
  return (
    <div className="rounded-xl border border-slate-200 bg-slate-50 p-3">
      <p className="text-[11px] font-medium text-slate-500">{title}</p>
      <p className="mt-1 text-base font-semibold text-ink">{value}</p>
      <p className="mt-1 text-xs text-slate-500">{detail}</p>
    </div>
  );
}

function AttentionDialog({
  accounts,
  error,
  failedJobs,
  isLoading,
  onClose,
  reasons,
}: {
  accounts: SyncRecord[];
  error: string | null;
  failedJobs: SyncRecord[];
  isLoading: boolean;
  onClose: () => void;
  reasons: Array<{ code: string; message: string }>;
}) {
  return (
    <Dialog
      title="Diagnóstico do status Atenção"
      description="Falhas atuais por conta e trabalhos de sincronização que ainda precisam análise operacional."
      size="wide"
      onClose={onClose}
      footer={<Button type="button" variant="secondary" onClick={onClose}>Fechar</Button>}
    >
      <div className="space-y-5">
        <div className="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">
          <p className="font-semibold">Por que isso ocorreu?</p>
          <p className="mt-1">O status Atenção é acionado quando o último job de uma conta ainda está em erro, há checkpoint crítico, resync pendente ou falhas de reconciliação abertas. Jobs antigos continuam no banco como histórico, mas não mantêm a conta em atenção quando existe execução mais nova bem-sucedida.</p>
          <Link className="mt-2 inline-flex text-xs font-semibold underline" to="/admin/jobs?status=failed">Abrir jobs com erro</Link>
        </div>

        {isLoading ? <LoadingState label="Carregando erros atuais..." /> : null}
        {error ? <ErrorState message={error} /> : null}

        <section>
          <h3 className="text-sm font-semibold text-ink">Motivos</h3>
          <div className="mt-2 space-y-2">
            {reasons.map((reason) => (
              <DiagnosticCard key={reason.code}>
                <p className="font-medium text-ink">{reason.message}</p>
                <p className="mt-1 font-mono text-xs text-slate-500">{reason.code}</p>
              </DiagnosticCard>
            ))}
          </div>
        </section>

        <section>
          <h3 className="text-sm font-semibold text-ink">Jobs com erro atual</h3>
          <div className="mt-2 space-y-2">
            {failedJobs.length === 0 ? <EmptyDiagnostic text="Nenhum job atual com erro retornado pela API." /> : null}
            {failedJobs.map((job, index) => (
              <DiagnosticCard key={text(job.id) || index}>
                <div className="flex flex-wrap items-start justify-between gap-3">
                  <div className="min-w-0">
                    <p className="truncate font-semibold text-ink" title={formatJobType(job.job_type)}>{formatJobType(job.job_type)}</p>
                    <p className="mt-1 break-all font-mono text-xs text-slate-500">{text(job.id) || '-'}</p>
                  </div>
                  <StatusBadge value={job.status ?? 'failed'} />
                </div>
                <DiagnosticGrid
                  items={[
                    ['Conta', text(job.calendar_account_id) || '-'],
                    ['Erro', text(job.error_code) || '-'],
                    ['Mensagem', text(job.error_message) || '-'],
                    ['Atualizado em', formatDate(job.updated_at)],
                  ]}
                />
              </DiagnosticCard>
            ))}
          </div>
        </section>

        <section>
          <h3 className="text-sm font-semibold text-ink">Contas que exigem atenção</h3>
          <div className="mt-2 space-y-2">
            {accounts.length === 0 ? <EmptyDiagnostic text="Nenhuma conta com falha atual, checkpoint crítico ou resync pendente." /> : null}
            {accounts.map((account, index) => {
              const job = latestJob(account);

              return (
                <DiagnosticCard key={text(account.id) || text(account.owner_email) || index}>
                  <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="min-w-0">
                      <p className="truncate font-semibold text-ink" title={text(account.owner_email)}>{text(account.owner_email) || '-'}</p>
                      <p className="mt-1 text-xs text-slate-500">Conta geral da plataforma · {text(account.provider) || '-'}</p>
                    </div>
                    <StatusBadge value={checkpointStatus(account)} />
                  </div>
                  <DiagnosticGrid
                    items={[
                      ['Último job', formatJobType(job?.job_type)],
                      ['Status do job', text(job?.status ?? account.last_job_status) || '-'],
                      ['Erro', errorCode(account) || '-'],
                      ['Mensagem', errorMessage(account) || '-'],
                      ['Última falha', formatDate(account.last_failed_sync_at)],
                      ['Requer resync', account.requires_resync === true ? 'Sim' : 'Não'],
                    ]}
                  />
                </DiagnosticCard>
              );
            })}
          </div>
        </section>
      </div>
    </Dialog>
  );
}

function DiagnosticCard({ children }: { children: ReactNode }) {
  return <article className="rounded-md border border-border bg-slate-50 p-3 text-sm">{children}</article>;
}

function EmptyDiagnostic({ text: value }: { text: string }) {
  return <div className="rounded-md border border-dashed border-border bg-white px-3 py-4 text-sm text-slate-500">{value}</div>;
}

function DiagnosticGrid({ items }: { items: Array<[string, string]> }) {
  return (
    <dl className="mt-3 grid gap-2 sm:grid-cols-2">
      {items.map(([label, value]) => (
        <div key={label} className="min-w-0 rounded border border-border bg-white px-2.5 py-2">
          <dt className="text-xs font-semibold uppercase tracking-wide text-slate-500">{label}</dt>
          <dd className="mt-1 break-words text-sm text-ink">{value}</dd>
        </div>
      ))}
    </dl>
  );
}

type DashboardStatusTone = 'operational' | 'warning' | 'danger';

function DashboardStatusBadge({ label, tone }: { label: string; tone: DashboardStatusTone }) {
  const classes = {
    operational: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    warning: 'border-amber-200 bg-amber-50 text-amber-800',
    danger: 'border-red-200 bg-red-50 text-red-700',
  };

  return <span className={`whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-semibold ${classes[tone]}`}>{label}</span>;
}

function dashboardStatusPresentation(data: Awaited<ReturnType<typeof adminApi.dashboard>> | undefined, failedJobsCount: number): {
  label: string;
  tone: DashboardStatusTone;
  reasonCardClass: string;
} {
  const reasonCodes = new Set((data?.status_reasons ?? []).map((reason) => reason.code));
  const countTone = metricTone(failedJobsCount);

  if (reasonCodes.has('failed_jobs') || reasonCodes.has('critical_reconciliation_findings')) {
    return {
      label: countTone === 'danger' ? 'Ação crítica' : 'Requer atenção',
      tone: countTone === 'danger' ? 'danger' : 'warning',
      reasonCardClass: countTone === 'danger' ? 'border-red-200 bg-red-50 text-red-900 hover:bg-red-100' : 'border-amber-200 bg-amber-50 text-amber-900 hover:bg-amber-100',
    };
  }

  if (data?.status === 'attention') {
    return {
      label: 'Requer atenção',
      tone: 'warning',
      reasonCardClass: 'border-amber-200 bg-amber-50 text-amber-900 hover:bg-amber-100',
    };
  }

  return {
    label: 'Operacional',
    tone: 'operational',
    reasonCardClass: 'border-emerald-200 bg-emerald-50 text-emerald-900',
  };
}

function metricTone(count: number): 'success' | 'warning' | 'danger' {
  if (count <= 0) return 'success';
  if (count < 10) return 'warning';
  return 'danger';
}

function accountStatuses(data: SyncRecord | undefined): SyncRecord[] {
  return Array.isArray(data?.account_statuses) ? data.account_statuses as SyncRecord[] : [];
}

function reprocessableJobs(data: SyncRecord | undefined): SyncRecord[] {
  return Array.isArray(data?.reprocessable_jobs) ? data.reprocessable_jobs as SyncRecord[] : [];
}

function hasSyncAttention(item: SyncRecord): boolean {
  if (item.sync_enabled === false) {
    return false;
  }

  const status = checkpointStatus(item);
  return hasFailure(item)
    || item.requires_resync === true
    || ['expired', 'reset', 'invalid_account', 'failed'].includes(status);
}

function hasFailure(item: SyncRecord): boolean {
  const job = latestJob(item);
  const status = text(job?.status ?? item.last_job_status);

  if (isFailedJobStatus(status)) {
    return true;
  }

  return job === null && Boolean(text(item.last_sync_error_code || item.last_job_error_code) || text(item.last_sync_error_message || item.last_job_error_message));
}

function errorCode(item: SyncRecord): string {
  const job = latestJob(item);
  if (job !== null && !isFailedJobStatus(text(job.status))) {
    return '';
  }

  return text(job?.error_code || item.last_sync_error_code || item.last_job_error_code);
}

function errorMessage(item: SyncRecord): string {
  const job = latestJob(item);
  if (job !== null && !isFailedJobStatus(text(job.status))) {
    return '';
  }

  return text(job?.error_message || item.last_sync_error_message || item.last_job_error_message);
}

function isFailedJobStatus(status: string): boolean {
  return status === 'failed' || status === 'permanent_error';
}

function checkpointStatus(item: SyncRecord): string {
  return text(item.checkpoint_status || recordValue(item.checkpoint)?.checkpoint_status || 'unknown');
}

function latestJob(item: SyncRecord): SyncRecord | null {
  return recordValue(item.latest_job);
}

function recordValue(value: unknown): SyncRecord | null {
  return value && typeof value === 'object' && !Array.isArray(value) ? value as SyncRecord : null;
}

function formatJobType(value: unknown): string {
  const raw = text(value);
  const labels: Record<string, string> = {
    sync_full_account: 'Sincronização completa',
    sync_incremental_account: 'Sincronização incremental',
    sync_range_account: 'Sincronização por intervalo',
    graph_calendar_global_create: 'Publicação de evento',
    graph_calendar_global_update: 'Atualização de evento',
    graph_calendar_global_delete: 'Exclusão de evento',
  };

  return labels[raw] ?? (raw.replace(/_/g, ' ') || '-');
}

function formatDate(value: unknown): string {
  return formatOperationalDateTime(value);
}

function text(value: unknown): string {
  return typeof value === 'string' ? value : '';
}
