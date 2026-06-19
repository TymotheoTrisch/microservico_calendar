import { AlertTriangle, CheckCircle2, Clock3, RotateCcw } from 'lucide-react';
import { Card } from '../../shared/components/ui/Card';
import type { IntegrationErrorRecord, SummaryTone } from './integrationErrorTypes';

type IntegrationErrorsSummaryProps = {
  total: number;
  items: IntegrationErrorRecord[];
};

export function IntegrationErrorsSummary({ total, items }: IntegrationErrorsSummaryProps) {
  const retryableOnPage = items.filter((item) => item.retryable === true).length;
  const unresolvedOnPage = items.filter((item) => !item.resolved_at).length;
  const resolvedOnPage = items.filter((item) => Boolean(item.resolved_at)).length;

  return (
    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
      <SummaryCard icon={AlertTriangle} title="Erros encontrados" value={total} description={`${items.length} registros nesta página`} tone={total > 0 ? 'danger' : 'success'} />
      <SummaryCard icon={Clock3} title="Pendentes na página" value={unresolvedOnPage} description="Erros ainda sem resolução registrada" tone={unresolvedOnPage > 0 ? 'warning' : 'success'} />
      <SummaryCard icon={RotateCcw} title="Nova tentativa" value={retryableOnPage} description="Falhas retentáveis visíveis nesta página" tone={retryableOnPage > 0 ? 'warning' : 'neutral'} />
      <SummaryCard icon={CheckCircle2} title="Resolvidos na página" value={resolvedOnPage} description="Falhas com resolução registrada" tone={resolvedOnPage > 0 ? 'success' : 'neutral'} />
    </div>
  );
}

function SummaryCard({ description, icon: Icon, title, tone = 'neutral', value }: { description: string; icon: typeof AlertTriangle; title: string; tone?: SummaryTone; value: unknown }) {
  const toneClass = {
    neutral: 'border-border bg-surface text-slate-600',
    success: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    warning: 'border-amber-200 bg-amber-50 text-amber-800',
    danger: 'border-red-200 bg-red-50 text-red-700',
  }[tone];

  return (
    <Card className="h-full">
      <div className="flex items-start justify-between gap-3">
        <div><p className="text-sm font-medium text-slate-600">{title}</p><p className="mt-2 text-3xl font-semibold text-ink">{String(value ?? 0)}</p></div>
        <span className={`inline-flex h-10 w-10 items-center justify-center rounded-md border ${toneClass}`}><Icon className="h-5 w-5" aria-hidden="true" /></span>
      </div>
      <p className="mt-3 text-sm text-slate-500">{description}</p>
    </Card>
  );
}
