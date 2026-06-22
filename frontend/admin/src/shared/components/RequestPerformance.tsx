import { useEffect, useState } from 'react';
import { Activity } from 'lucide-react';
import type { RequestMetric } from '../../api/httpClient';

export function RequestPerformance() {
  const [metric, setMetric] = useState<RequestMetric | null>(null);

  useEffect(() => {
    const update = (event: Event) => setMetric((event as CustomEvent<RequestMetric>).detail);
    window.addEventListener('admin-api-metric', update);
    return () => window.removeEventListener('admin-api-metric', update);
  }, []);

  if (!metric) return null;
  const tone = metric.durationMs >= 1000 ? 'border-red-200 bg-red-50 text-red-800' : metric.durationMs >= 500 ? 'border-amber-200 bg-amber-50 text-amber-800' : 'border-emerald-200 bg-emerald-50 text-emerald-800';

  return (
    <div className={`fixed bottom-3 right-3 z-40 flex items-center gap-2 rounded-full border px-3 py-1.5 text-xs shadow-panel ${tone}`} title={`${metric.method} ${metric.url} - HTTP ${metric.status}`}>
      <Activity className="h-3.5 w-3.5" aria-hidden="true" />
      API {metric.durationMs} ms
    </div>
  );
}
