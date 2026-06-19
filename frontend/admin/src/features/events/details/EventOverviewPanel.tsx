import type { ReactNode } from 'react';
import { OperationStateBadge, PublicationStateBadge } from '../EventBadges';
import { StatusBadge } from '../../../shared/components/StatusBadge';
import type { AdminEventDetail } from '../../../types/admin';
import { translateRecommendedAction } from './eventDetailsFormatters';
import { TruncatedValue } from './EventDetailPrimitives';

export function EventOverview({ detail }: { detail: AdminEventDetail }) {
  const diagnostics = detail.publication_diagnostics ?? {};

  return (
    <section className="rounded-lg border border-border bg-surface shadow-sm">
      <div className="grid gap-0 divide-y divide-border lg:grid-cols-4 lg:divide-x lg:divide-y-0">
        <OverviewItem label="Estado atual" value={<StatusBadge value={detail.summary.current_state ?? detail.event.status} />} />
        <OverviewItem label="Publicação" value={<PublicationStateBadge value={String(diagnostics.state ?? '') || null} />} />
        <OverviewItem label="Operação Graph" value={<OperationStateBadge value={String(diagnostics.operation_state ?? '') || null} />} />
        <OverviewItem label="Ação recomendada" value={<TruncatedValue value={translateRecommendedAction(detail.summary.recommended_action)} strong />} />
      </div>
    </section>
  );
}

function OverviewItem({ label, value }: { label: string; value: ReactNode }) {
  return (
    <div className="min-w-0 px-4 py-3">
      <p className="truncate text-xs font-semibold uppercase tracking-wide text-slate-500" title={label}>{label}</p>
      <div className="mt-2 min-w-0 text-sm font-semibold text-ink">{value}</div>
    </div>
  );
}
