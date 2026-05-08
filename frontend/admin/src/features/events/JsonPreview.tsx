import { useState } from 'react';
import { ChevronDown, ChevronRight } from 'lucide-react';
import { Button } from '../../shared/components/ui/Button';

type JsonPreviewProps = {
  title: string;
  data: unknown;
  defaultOpen?: boolean;
};

export function JsonPreview({ title, data, defaultOpen = false }: JsonPreviewProps) {
  const [open, setOpen] = useState(defaultOpen);

  return (
    <section className="rounded-md border border-border bg-surface">
      <div className="flex items-center justify-between gap-3 border-b border-border px-4 py-3">
        <h2 className="text-sm font-semibold text-ink">{title}</h2>
        <Button className="h-8 px-2" variant="secondary" type="button" onClick={() => setOpen((value) => !value)}>
          {open ? <ChevronDown className="h-4 w-4" aria-hidden="true" /> : <ChevronRight className="h-4 w-4" aria-hidden="true" />}
        </Button>
      </div>
      {open ? (
        <pre className="max-h-96 overflow-auto p-4 text-xs leading-5 text-slate-700">
          {JSON.stringify(data ?? null, null, 2)}
        </pre>
      ) : null}
    </section>
  );
}
