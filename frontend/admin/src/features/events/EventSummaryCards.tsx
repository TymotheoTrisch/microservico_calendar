import type { AdminEventDetail } from '../../types/admin';
import { Card } from '../../shared/components/ui/Card';
import { OperationStateBadge, PublicationStateBadge } from './EventBadges';

export function EventSummaryCards({ detail }: { detail: AdminEventDetail }) {
  return (
    <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
      <Card>
        <p className="text-sm text-slate-600">Estado atual</p>
        <p className="mt-2 break-words text-xl font-semibold text-ink">{detail.summary.current_state ?? 'indefinido'}</p>
      </Card>
      <Card>
        <p className="text-sm text-slate-600">Publication</p>
        <div className="mt-2">
          <PublicationStateBadge value={String(detail.publication_diagnostics?.state ?? '') || null} />
        </div>
      </Card>
      <Card>
        <p className="text-sm text-slate-600">Operacao</p>
        <div className="mt-2">
          <OperationStateBadge value={String(detail.publication_diagnostics?.operation_state ?? '') || null} />
        </div>
      </Card>
      <Card>
        <p className="text-sm text-slate-600">Acao recomendada</p>
        <p className="mt-2 break-words text-xl font-semibold text-ink">{detail.summary.recommended_action}</p>
      </Card>
    </div>
  );
}
