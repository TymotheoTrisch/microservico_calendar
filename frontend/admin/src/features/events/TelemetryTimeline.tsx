import type { AdminEventTelemetry } from '../../types/admin';
import { Card } from '../../shared/components/ui/Card';
import { formatOperationalDateTime } from '../../shared/formatters/dateTime';
import { cn } from '../../shared/utils/cn';

export function TelemetryTimeline({ telemetry }: { telemetry: AdminEventTelemetry }) {
  if (telemetry.timeline.length === 0) {
    return <Card className="text-sm text-slate-600">Sem eventos de timeline para este registro.</Card>;
  }

  return (
    <section className="space-y-3">
      {telemetry.timeline.map((item, index) => (
        <div key={`${item.reference_id}-${item.type}-${index}`} className="grid gap-3 md:grid-cols-[180px_1fr]">
          <div className="text-sm text-slate-500">{formatDate(item.timestamp)}</div>
          <Card className={cn('border-l-4', item.severity === 'error' && 'border-l-danger', item.severity === 'warning' && 'border-l-amber-500', item.severity === 'info' && 'border-l-accent')}>
            <div className="flex flex-wrap items-center gap-2">
              <h3 className="font-semibold text-ink">{item.title}</h3>
              <span className="rounded bg-muted px-2 py-1 text-xs text-slate-600">{item.type}</span>
              <span className="rounded bg-muted px-2 py-1 text-xs text-slate-600">{item.severity}</span>
            </div>
            <p className="mt-2 text-sm text-slate-700">{item.description}</p>
            <p className="mt-2 break-all text-xs text-slate-500">{item.reference_id}</p>
          </Card>
        </div>
      ))}
    </section>
  );
}

function formatDate(value: string): string {
  return formatOperationalDateTime(value, { variant: 'full' });
}
