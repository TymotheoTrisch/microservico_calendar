import type { ReactNode } from 'react';
import { cn } from '../../../shared/utils/cn';

export function IconButton({ label, children, onClick }: { label: string; children: ReactNode; onClick: () => void }) {
  return (
    <button type="button" className="inline-flex h-9 w-9 items-center justify-center rounded-md border border-border bg-white text-slate-600 hover:bg-slate-50 hover:text-ink" aria-label={label} title={label} onClick={onClick}>
      {children}
    </button>
  );
}

export function CalendarSelect({ label, value, children, onChange }: { label: string; value: string; children: ReactNode; onChange: (value: string) => void }) {
  return (
    <label className="block">
      <span className="mb-1 block text-xs font-semibold text-slate-600">{label}</span>
      <select className="admin-input" value={value} onChange={(event) => onChange(event.target.value)}>
        {children}
      </select>
    </label>
  );
}

export function PreviewLine({ icon, value }: { icon: ReactNode; value: string }) {
  return (
    <div className="flex min-w-0 items-center gap-2">
      <span className="shrink-0 text-slate-400">{icon}</span>
      <span className="truncate">{value}</span>
    </div>
  );
}

export function ModalField({ icon, label, value }: { icon: ReactNode; label: string; value: string }) {
  return (
    <div className="grid grid-cols-[32px_minmax(0,1fr)] gap-3">
      <span className="mt-1 text-slate-400">{icon}</span>
      <TextBlock label={label} value={value} />
    </div>
  );
}

export function TextBlock({ label, value, mono = false }: { label: string; value: string; mono?: boolean }) {
  return (
    <div className="min-w-0">
      <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">{label}</p>
      <p className={cn('mt-1 truncate text-sm font-medium text-ink', mono && 'font-mono text-xs')} title={value}>{value}</p>
    </div>
  );
}
