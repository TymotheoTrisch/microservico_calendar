import { DatabaseZap, RefreshCw, Wrench } from 'lucide-react';
import { Button } from '../../../shared/components/ui/Button';
import type { AdminEventDetail } from '../../../types/admin';
import { eventActionState, translateRecommendedAction } from './eventDetailsFormatters';
import type { EventAction } from './eventDetailsTypes';
import { TruncatedValue } from './EventDetailPrimitives';

export function ActionPanel({ detail, isPending, onAction }: { detail: AdminEventDetail; isPending: boolean; onAction: (type: EventAction) => void }) {
  const actionState = eventActionState(detail);

  return (
    <section className="rounded-lg border border-border bg-surface px-4 py-3 shadow-sm">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="min-w-0">
          <h2 className="text-base font-semibold text-ink">Ações operacionais</h2>
          <TruncatedValue value={translateRecommendedAction(detail.summary.recommended_action)} className="mt-0.5 text-sm text-slate-600" />
        </div>
        <div className="flex flex-wrap gap-2">
          {actionState.canReprocess ? (
            <Button type="button" disabled={isPending} onClick={() => onAction('reprocess')}>
              <RefreshCw className="h-4 w-4" aria-hidden="true" />
              Reprocessar
            </Button>
          ) : null}
          {actionState.canRehydrate ? (
            <Button type="button" variant="secondary" disabled={isPending} onClick={() => onAction('rehydrate')}>
              <DatabaseZap className="h-4 w-4" aria-hidden="true" />
              Reidratar
            </Button>
          ) : null}
          <Button
            type="button"
            variant="danger"
            disabled={isPending || !actionState.canRepair}
            title={actionState.canRepair ? 'Avalia reparo seguro sem recriar Graph às cegas.' : 'Ação indisponível para o estado atual.'}
            onClick={() => onAction('repair')}
          >
            <Wrench className="h-4 w-4" aria-hidden="true" />
            Reparar publicação
          </Button>
        </div>
      </div>
    </section>
  );
}
