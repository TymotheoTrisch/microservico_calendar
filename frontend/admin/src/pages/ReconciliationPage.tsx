import { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { adminApi } from '../api/adminApi';
import { DataTable } from '../shared/components/DataTable';
import { ErrorState, LoadingState } from '../shared/components/States';
import { FilterBar } from '../shared/components/FilterBar';
import { JsonPreview } from '../shared/components/JsonPreview';
import { PageHeader } from '../shared/components/PageHeader';
import { StatusBadge } from '../shared/components/StatusBadge';
import { Button } from '../shared/components/ui/Button';
import { Card } from '../shared/components/ui/Card';
import { formatOperationalDateTime } from '../shared/formatters/dateTime';
import type { AdminListFilters, AdminReconciliationAlert, AdminReconciliationExecutiveSummary, AdminReconciliationFinding } from '../types/admin';

export function ReconciliationPage() {
  const [filters, setFilters] = useState<AdminListFilters>({ page: 1, per_page: 25, status: 'open' });
  const queryClient = useQueryClient();
  const query = useQuery({
    queryKey: ['admin-reconciliation-findings', filters],
    queryFn: () => adminApi.reconciliationFindings(filters),
  });
  const summary = useQuery({
    queryKey: ['admin-reconciliation-summary'],
    queryFn: adminApi.reconciliationSummary,
  });
  const alerts = useQuery({
    queryKey: ['admin-reconciliation-alerts'],
    queryFn: () => adminApi.reconciliationAlerts({ status: 'open', per_page: 10 }),
  });
  const action = useMutation<unknown, Error, { id: string; type: 'run' | 'ignore' }>({
    mutationFn: (input: { id: string; type: 'run' | 'ignore' }) =>
      input.type === 'run' ? adminApi.runReconciliationAction(input.id) : adminApi.ignoreReconciliationFinding(input.id, 'Ignorado pelo painel administrativo.'),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['admin-reconciliation-findings'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-reconciliation-summary'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-reconciliation-alerts'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-event-telemetry'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-jobs'] });
    },
  });
  const acknowledgeAlert = useMutation<unknown, Error, string>({
    mutationFn: (id: string) => adminApi.acknowledgeReconciliationAlert(id),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['admin-reconciliation-alerts'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-reconciliation-summary'] });
    },
  });
  const items = useMemo(() => query.data?.items ?? [], [query.data?.items]);

  return (
    <>
      <PageHeader
        title="Reconciliação"
        description="Achados operacionais locais para eventos Calendar Global, ações seguras e revisão manual controlada."
      />

      <div className="space-y-4">
        {summary.data ? <ExecutiveSummaryCards summary={summary.data} /> : null}
        {alerts.data && alerts.data.length > 0 ? <AlertsList alerts={alerts.data} pending={acknowledgeAlert.isPending} onAcknowledge={(id) => acknowledgeAlert.mutate(id)} /> : null}

        <FilterBar search={filters.search} onSearchChange={(search) => setFilters((current) => ({ ...current, search, page: 1 }))} onClear={() => setFilters({ page: 1, per_page: 25, status: 'open' })}>
          <SelectFilter label="Status" value={filters.status ?? ''} options={['open', 'running_action', 'resolved', 'ignored', 'failed_repair', 'reopened']} onChange={(status) => setFilters((current) => ({ ...current, status, page: 1 }))} />
          <SelectFilter label="Severidade" value={filters.severity ?? ''} options={['critical', 'error', 'warning', 'info']} onChange={(severity) => setFilters((current) => ({ ...current, severity, page: 1 }))} />
          <SelectFilter label="Código" value={filters.finding_code ?? ''} options={summary.data?.top_finding_codes.map((item) => item.finding_code) ?? []} onChange={(finding_code) => setFilters((current) => ({ ...current, finding_code, page: 1 }))} />
          <SelectFilter label="Ação" value={filters.recommended_action ?? ''} options={['reprocess_failed_job', 'rehydrate_event', 'run_range_sync', 'mark_requires_manual_review', 'refresh_publication_diagnostics', 'none']} onChange={(recommended_action) => setFilters((current) => ({ ...current, recommended_action, page: 1 }))} />
          <QuickFilters onFilter={(patch) => setFilters((current) => ({ ...current, ...patch, page: 1 }))} />
        </FilterBar>

        {query.isLoading ? <LoadingState label="Carregando findings de reconciliação..." /> : null}
        {query.isError ? <ErrorState message={query.error.message} /> : null}
        {action.isError ? <ErrorState message={action.error.message} /> : null}
        {action.isSuccess ? <div className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700">Ação registrada.</div> : null}

        {query.data ? (
          <>
            <DataTable
              items={items}
              emptyMessage="Nenhum finding encontrado."
              columns={[
                { key: 'severity', header: 'Severidade', render: (item) => <StatusBadge value={item.severity} /> },
                {
                  key: 'code',
                  header: 'Código',
                  render: (item) =>
                    item.id ? (
                      <Link className="font-semibold text-accent hover:underline" to={`/admin/reconciliation/${item.id}`}>
                        {item.finding_code}
                      </Link>
                    ) : (
                      item.finding_code
                    ),
                },
                { key: 'owner', header: 'Owner', render: (item) => String(item.owner_email ?? item.account?.owner_email ?? '-') },
                {
                  key: 'event',
                  header: 'Evento',
                  render: (item) =>
                    item.calendar_event_id ? (
                      <Link className="font-mono text-xs text-accent hover:underline" to={`/admin/events/${item.calendar_event_id}`}>
                        {item.calendar_event_id}
                      </Link>
                    ) : (
                      '-'
                    ),
                },
                { key: 'status', header: 'Status', render: (item) => <StatusBadge value={item.status ?? 'open'} /> },
                { key: 'action', header: 'Ação recomendada', render: (item) => translateAction(item.recommended_action) },
                {
                  key: 'job',
                  header: 'Job',
                  render: (item) => {
                    const job = item.latest_job;
                    const jobId = typeof job?.id === 'string' ? job.id : null;
                    return jobId ? (
                      <Link className="font-mono text-xs text-accent hover:underline" to={`/admin/jobs/${jobId}`}>
                        {String(job?.status ?? jobId)}
                      </Link>
                    ) : (
                      '-'
                    );
                  },
                },
                { key: 'detected', header: 'Detectado em', render: (item) => formatDate(item.detected_at ?? item.created_at) },
                {
                  key: 'actions',
                  header: 'Ações',
                  render: (item) => <FindingActions finding={item} pending={action.isPending} onAction={(type) => item.id && action.mutate({ id: item.id, type })} />,
                },
              ]}
            />
            {items[0] ? <JsonPreview title="Ver payload técnico do finding mais recente" data={items[0]} /> : null}
          </>
        ) : null}
      </div>
    </>
  );
}

function ExecutiveSummaryCards({ summary }: { summary: AdminReconciliationExecutiveSummary }) {
  return (
    <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
      <SummaryCard title="Abertos" value={summary.total_open} />
      <SummaryCard title="Críticos" value={summary.total_critical} tone="danger" />
      <SummaryCard title="Auto-repairável" value={summary.total_auto_repairable} />
      <SummaryCard title="Revisão manual" value={summary.total_manual_review} />
      <Card className="md:col-span-2 xl:col-span-4">
        <div className="grid gap-3 md:grid-cols-3">
          <p className="text-sm text-slate-600">Scheduler: <strong>{summary.scheduler_enabled ? 'ativo' : 'inativo por configuração'}</strong></p>
          <p className="text-sm text-slate-600">Auto-repair: <strong>{summary.auto_repair_enabled ? 'ativo' : 'inativo por configuração'}</strong></p>
          <p className="text-sm text-slate-600">Última execução: <strong>{formatDate(summary.last_scheduler_run)}</strong></p>
        </div>
        <p className="mt-3 text-sm font-medium text-ink">{summary.recommended_focus}</p>
        {summary.top_finding_codes.length > 0 ? (
          <div className="mt-3 flex flex-wrap gap-2">
            {summary.top_finding_codes.map((item) => (
              <span key={item.finding_code} className="rounded-md border border-border bg-muted px-2 py-1 text-xs text-slate-700">
                {item.finding_code}: {item.total}
              </span>
            ))}
          </div>
        ) : null}
      </Card>
    </div>
  );
}

function SelectFilter({ label, value, options, onChange }: { label: string; value: string; options: string[]; onChange: (value: string | undefined) => void }) {
  return (
    <select className="h-10 rounded-md border border-border px-3 text-sm" aria-label={label} value={value} onChange={(event) => onChange(event.target.value || undefined)}>
      <option value="">{label}</option>
      {Array.from(new Set(options.filter(Boolean))).map((option) => (
        <option key={option} value={option}>
          {translateAction(option)}
        </option>
      ))}
    </select>
  );
}

function SummaryCard({ title, value, tone = 'default' }: { title: string; value: number | string; tone?: 'default' | 'danger' }) {
  return (
    <Card className={tone === 'danger' ? 'border-red-200 bg-red-50' : undefined}>
      <p className="text-sm font-medium text-slate-600">{title}</p>
      <p className="mt-2 text-2xl font-semibold text-ink">{value}</p>
    </Card>
  );
}

function AlertsList({ alerts, pending, onAcknowledge }: { alerts: AdminReconciliationAlert[]; pending: boolean; onAcknowledge: (id: string) => void }) {
  return (
    <Card>
      <div className="mb-3 flex items-center justify-between gap-3">
        <h2 className="text-base font-semibold text-ink">Alertas de reconciliação</h2>
        <StatusBadge value={`${alerts.length} aberto(s)`} />
      </div>
      <div className="space-y-2">
        {alerts.map((alert) => (
          <div key={alert.id} className="flex flex-col gap-2 rounded-md border border-border p-3 md:flex-row md:items-center md:justify-between">
            <div>
              <div className="flex flex-wrap items-center gap-2">
                <StatusBadge value={alert.severity} />
                <span className="font-mono text-xs text-slate-500">{alert.alert_code}</span>
              </div>
              <p className="mt-1 text-sm text-ink">{alert.message}</p>
              <p className="text-xs text-slate-500">{formatDate(alert.created_at)}</p>
            </div>
            <Button type="button" variant="secondary" disabled={pending} onClick={() => onAcknowledge(alert.id)}>
              Reconhecer
            </Button>
          </div>
        ))}
      </div>
    </Card>
  );
}

function QuickFilters({ onFilter }: { onFilter: (patch: AdminListFilters) => void }) {
  return (
    <div className="flex flex-wrap gap-2 md:col-span-3">
      <Button type="button" variant="secondary" onClick={() => onFilter({ status: 'open', severity: 'critical', only_auto_repairable: undefined, manual_review_only: undefined })}>
        Críticos
      </Button>
      <Button type="button" variant="secondary" onClick={() => onFilter({ status: 'open', severity: 'error', only_auto_repairable: undefined, manual_review_only: undefined })}>
        Erro
      </Button>
      <Button type="button" variant="secondary" onClick={() => onFilter({ status: 'open', severity: undefined, only_auto_repairable: true, manual_review_only: undefined })}>
        Auto-repairável
      </Button>
      <Button type="button" variant="secondary" onClick={() => onFilter({ status: 'open', severity: undefined, only_auto_repairable: undefined, manual_review_only: true })}>
        Revisão manual
      </Button>
    </div>
  );
}

function FindingActions({ finding, pending, onAction }: { finding: AdminReconciliationFinding; pending: boolean; onAction: (type: 'run' | 'ignore') => void }) {
  return (
    <div className="flex flex-wrap gap-2">
      {finding.safe_to_run ? (
        <Button className="h-8 px-2" type="button" disabled={pending} onClick={() => window.confirm('Executar ação segura deste finding?') && onAction('run')}>
          Executar
        </Button>
      ) : null}
      {finding.status === 'open' || finding.status === undefined ? (
        <Button className="h-8 px-2" variant="secondary" type="button" disabled={pending} onClick={() => window.confirm('Ignorar este finding?') && onAction('ignore')}>
          Ignorar
        </Button>
      ) : null}
    </div>
  );
}

function translateAction(value?: string | null): string {
  const labels: Record<string, string> = {
    reprocess_failed_job: 'Reprocessar job falho',
    rehydrate_event: 'Reidratar evento',
    run_range_sync: 'Executar sync por intervalo',
    mark_requires_manual_review: 'Revisão manual',
    refresh_publication_diagnostics: 'Atualizar diagnostics',
    none: 'Nenhuma ação',
  };

  return value ? labels[value] ?? value : '-';
}

function formatDate(value?: string | null): string {
  return formatOperationalDateTime(value);
}
