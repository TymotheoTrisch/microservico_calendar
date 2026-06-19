import { Card } from '../../shared/components/ui/Card';
import { StatusBadge } from '../../shared/components/StatusBadge';
import { Button } from '../../shared/components/ui/Button';
import { formatReconciliationDate } from './reconciliationFormatters';
import { TruncatedText } from './TruncatedText';
import type { AdminReconciliationAlert } from '../../types/admin';

type ReconciliationAlertsProps = {
  alerts: AdminReconciliationAlert[];
  pending: boolean;
  onAcknowledge: (id: string) => void;
};

export function ReconciliationAlerts({ alerts, pending, onAcknowledge }: ReconciliationAlertsProps) {
  return (
    <Card className="space-y-3">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-base font-semibold text-ink">Avisos abertos</h2>
          <p className="mt-1 text-sm text-slate-600">Alertas agregados gerados pela rotina de reconciliação.</p>
        </div>
        <StatusBadge value={`${alerts.length} aberto(s)`} />
      </div>
      <div className="grid gap-2 xl:grid-cols-2">
        {alerts.map((alert) => (
          <div key={alert.id} className="rounded-lg border border-border p-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div className="flex min-w-0 flex-wrap items-center gap-2">
                <StatusBadge value={alert.severity} />
                <TruncatedText value={alert.alert_code} className="max-w-[260px] font-mono text-xs text-slate-500" />
              </div>
              <Button type="button" className="h-8 px-3" variant="secondary" disabled={pending} onClick={() => onAcknowledge(alert.id)}>
                Reconhecer
              </Button>
            </div>
            <TruncatedText value={alert.message} className="mt-2 max-w-full text-sm text-ink" />
            <p className="mt-1 text-xs text-slate-500">{formatReconciliationDate(alert.created_at)}</p>
          </div>
        ))}
      </div>
    </Card>
  );
}
