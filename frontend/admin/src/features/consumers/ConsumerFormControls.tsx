import type { InputHTMLAttributes, ReactNode } from 'react';
import { CircleHelp } from 'lucide-react';

export function FormSection({ title, description, children }: { title: ReactNode; description: string; children: ReactNode }) {
  return <section className="space-y-3 rounded-md border border-border bg-slate-50/60 p-4"><div><h3 className="font-semibold text-ink">{title}</h3><p className="mt-1 text-sm text-slate-500">{description}</p></div>{children}</section>;
}

export function InputField({ label, mono = false, ...props }: InputHTMLAttributes<HTMLInputElement> & { label: ReactNode; mono?: boolean }) {
  return <label className="block"><span className="mb-1 block text-xs font-medium text-slate-600">{label}</span><input className={`admin-input ${mono ? 'font-mono text-xs' : ''}`} {...props} /></label>;
}

export function ToggleField({ checked, onChange, title, description }: { checked: boolean; onChange: (value: boolean) => void; title: ReactNode; description: string }) {
  return <label className="flex cursor-pointer items-start gap-3 rounded-md border border-border bg-white p-3"><input className="mt-1" type="checkbox" checked={checked} onChange={(event) => onChange(event.target.checked)} /><span><span className="block text-sm font-semibold text-ink">{title}</span><span className="mt-1 block text-xs text-slate-500">{description}</span></span></label>;
}

export function FieldLabel({ label, help }: { label: string; help: string }) {
  return <span className="inline-flex items-center gap-1.5">{label}<HelpTooltip text={help} /></span>;
}

export function HelpTooltip({ text }: { text: string }) {
  return (
    <span className="inline-flex text-slate-400" title={text} aria-label={text}>
      <CircleHelp className="h-3.5 w-3.5" aria-hidden="true" />
    </span>
  );
}

export function Notice({ tone, children }: { tone: 'warning' | 'danger'; children: ReactNode }) {
  return <div className={`rounded-md border px-3 py-2 text-sm ${tone === 'danger' ? 'border-red-200 bg-red-50 text-red-800' : 'border-amber-200 bg-amber-50 text-amber-800'}`}>{children}</div>;
}

export function FilterField({ label, children }: { label: string; children: ReactNode }) {
  return <label className="block"><span className="mb-1 block text-xs font-medium text-slate-600">{label}</span>{children}</label>;
}
