import { AlertTriangle, CheckCircle2, Clock3, DatabaseZap } from 'lucide-react';
import { Card } from '../../shared/components/ui/Card';

type SyncStatusSummaryProps = {
  accountsOnPage: number;
  failedAccounts: number;
  healthyAccounts: number;
  pendingAccounts: number;
  totalAccounts: number;
  onOpenErrors: () => void;
};

export function SyncStatusSummary({
  accountsOnPage,
  failedAccounts,
  healthyAccounts,
  onOpenErrors,
  pendingAccounts,
  totalAccounts,
}: SyncStatusSummaryProps) {
  return (
    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
      <SummaryCard icon={DatabaseZap} title="Contas no escopo" value={totalAccounts} description={`${accountsOnPage} nesta página; ${totalAccounts} no filtro atual`} />
      <SummaryCard icon={CheckCircle2} title="Sem atenção" value={healthyAccounts} description="Contas sem falha local, resync pendente ou checkpoint crítico" tone="success" />
      <SummaryCard icon={Clock3} title="Trabalhos pendentes" value={pendingAccounts} description="Contas no filtro atual com trabalho pendente, em fila ou em execução" tone={pendingAccounts > 0 ? 'warning' : 'neutral'} />
      <button type="button" className="text-left" onClick={onOpenErrors}>
        <SummaryCard
          icon={AlertTriangle}
          title="Sincronizações com erro"
          value={failedAccounts}
          description="Contas no filtro atual cujo último trabalho ainda falhou"
          tone={failedAccounts > 0 ? 'danger' : 'success'}
        />
      </button>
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
  icon: typeof DatabaseZap;
  title: string;
  tone?: 'neutral' | 'success' | 'warning' | 'danger';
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
