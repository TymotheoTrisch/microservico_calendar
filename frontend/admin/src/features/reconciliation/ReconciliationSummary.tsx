import { AlertTriangle, CheckCircle2, Clock3, Filter, ShieldCheck, Wrench } from 'lucide-react';
import { Card } from '../../shared/components/ui/Card';
import { formatReconciliationDate } from './reconciliationFormatters';
import type { AdminReconciliationExecutiveSummary } from '../../types/admin';

type Tone = 'neutral' | 'success' | 'warning' | 'danger';

type ReconciliationSummaryProps = {
  summary: AdminReconciliationExecutiveSummary;
};

export function ReconciliationSummary({ summary }: ReconciliationSummaryProps) {
  return (
    <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-5">
      <SummaryCard icon={Filter} title="Abertos" value={summary.total_open} />
      <SummaryCard icon={AlertTriangle} title="Críticos" value={summary.total_critical} tone="danger" />
      <SummaryCard icon={Wrench} title="Auto-repairável" value={summary.total_auto_repairable} tone="success" />
      <SummaryCard icon={ShieldCheck} title="Revisão manual" value={summary.total_manual_review} tone="warning" />
      <SummaryCard icon={CheckCircle2} title="Ignorados" value={summary.total_ignored} />
      <Card className="md:col-span-2 xl:col-span-5">
        <div className="grid gap-3 md:grid-cols-3">
          <StateLine label="Scheduler" value={summary.scheduler_enabled ? 'Ativo' : 'Inativo por configuração'} />
          <StateLine label="Auto-repair" value={summary.auto_repair_enabled ? 'Ativo' : 'Inativo por configuração'} />
          <StateLine label="Última execução" value={formatReconciliationDate(summary.last_scheduler_run)} />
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

function SummaryCard({ icon: Icon, title, value, tone = 'neutral' }: { icon: typeof Clock3; title: string; value: number | string; tone?: Tone }) {
  const toneClass = {
    neutral: 'border-slate-200 bg-slate-50 text-slate-700',
    success: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    warning: 'border-amber-200 bg-amber-50 text-amber-700',
    danger: 'border-red-200 bg-red-50 text-red-700',
  }[tone];

  return (
    <Card>
      <div className="flex items-center gap-3">
        <span className={`inline-flex h-10 w-10 items-center justify-center rounded-md border ${toneClass}`}>
          <Icon className="h-4 w-4" aria-hidden="true" />
        </span>
        <div>
          <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">{title}</p>
          <p className="mt-1 text-2xl font-semibold text-ink">{value}</p>
        </div>
      </div>
    </Card>
  );
}

function StateLine({ label, value }: { label: string; value: string }) {
  return (
    <div className="rounded-md border border-border bg-muted/50 px-3 py-2">
      <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">{label}</p>
      <p className="mt-1 font-semibold text-ink">{value}</p>
    </div>
  );
}
