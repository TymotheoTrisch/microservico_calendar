import { AlertTriangle, Clock3, ListChecks, RotateCcw } from 'lucide-react';
import { Card } from '../../shared/components/ui/Card';
import { numberValue } from './jobFormatters';
import type { JobRecord, SummaryTone } from './jobTypes';

type JobsSummaryProps = {
  items: JobRecord[];
  reprocessPending: boolean;
  summary: Record<string, unknown>;
  total: number;
};

export function JobsSummary({ items, reprocessPending, summary, total }: JobsSummaryProps) {
  const failedCount = numberValue(summary.failed);
  const pendingCount = numberValue(summary.pending);
  const acknowledgedFailedCount = numberValue(summary.acknowledged_failed);
  const reprocessableCount = numberValue(summary.reprocessable);

  return (
    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
      <SummaryCard icon={ListChecks} title="Trabalhos encontrados" value={total} description={`${items.length} registros nesta página`} />
      <SummaryCard icon={Clock3} title="Em andamento" value={pendingCount} description="Pendentes, em fila ou em execução nos filtros atuais" tone={pendingCount > 0 ? 'warning' : 'neutral'} />
      <SummaryCard icon={AlertTriangle} title="Falhas não vistas" value={failedCount} description={`${acknowledgedFailedCount} job(s) falho(s) ja marcados como vistos`} tone={failedCount > 0 ? 'danger' : 'success'} />
      <SummaryCard icon={RotateCcw} title="Reprocessáveis" value={reprocessPending ? 'Em curso' : reprocessableCount} description="Trabalhos falhos nos filtros atuais que ainda nao foram vistos" tone={reprocessableCount > 0 ? 'warning' : 'neutral'} />
    </div>
  );
}

function SummaryCard({
  description,
  icon: Icon,
  title,
  tone = 'neutral',
  value,
}: {
  description: string;
  icon: typeof ListChecks;
  title: string;
  tone?: SummaryTone;
  value: unknown;
}) {
  const toneClass = {
    neutral: 'border-border bg-surface text-slate-600',
    success: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    warning: 'border-amber-200 bg-amber-50 text-amber-800',
    danger: 'border-red-200 bg-red-50 text-red-700',
  }[tone];

  return (
    <Card className="h-full">
      <div className="flex items-start justify-between gap-3">
        <div>
          <p className="text-sm font-medium text-slate-600">{title}</p>
          <p className="mt-2 text-3xl font-semibold text-ink">{String(value ?? 0)}</p>
        </div>
        <span className={`inline-flex h-10 w-10 items-center justify-center rounded-md border ${toneClass}`}>
          <Icon className="h-5 w-5" aria-hidden="true" />
        </span>
      </div>
      <p className="mt-3 text-sm text-slate-500">{description}</p>
    </Card>
  );
}
