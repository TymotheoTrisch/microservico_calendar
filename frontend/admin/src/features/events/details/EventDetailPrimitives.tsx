import type { ReactNode } from 'react';
import { HelpCircle } from 'lucide-react';
import { Section } from '../../../shared/components/Section';
import {
  fieldLabel,
  formatRecordSubtitle,
  formatRecordValue,
  formatTechnicalValue,
  isIdentifierKey,
  prioritizedEntries,
} from './eventDetailsFormatters';

export function PanelHeader({ title, description }: { title: string; description?: string }) {
  return (
    <header className="min-w-0 border-b border-border px-4 py-3">
      <h2 className="truncate font-semibold text-ink" title={title}>{title}</h2>
      {description ? <p className="mt-0.5 truncate text-sm text-slate-600" title={description}>{description}</p> : null}
    </header>
  );
}

export function InfoField({ label, value, wide = false, mono = false }: { label: string; value: ReactNode; wide?: boolean; mono?: boolean }) {
  return (
    <div className={wide ? 'min-w-0 sm:col-span-2' : 'min-w-0'}>
      <dt className="truncate text-xs font-semibold uppercase tracking-wide text-slate-500" title={label}>{label}</dt>
      <dd className="mt-1 min-w-0 text-sm font-medium text-ink">
        {typeof value === 'string' ? <TruncatedValue value={value} mono={mono} /> : value}
      </dd>
    </div>
  );
}

export function InlineInfo({ label, value }: { label: string; value: string }) {
  return (
    <div className="flex min-w-0 items-center justify-between gap-3">
      <dt className="text-xs font-semibold uppercase tracking-wide text-slate-500">{label}</dt>
      <dd className="min-w-0 text-right text-sm font-medium text-ink">
        <TruncatedValue value={value} />
      </dd>
    </div>
  );
}

export function HelpTip({ text }: { text: string }) {
  return (
    <span className="inline-flex shrink-0 text-slate-400" title={text} aria-label={text}>
      <HelpCircle className="h-3.5 w-3.5" aria-hidden="true" />
    </span>
  );
}

export function TruncatedValue({ value, className = '', mono = false, strong = false }: { value: string; className?: string; mono?: boolean; strong?: boolean }) {
  return (
    <span
      className={[
        'block max-w-full truncate',
        mono ? 'font-mono text-xs' : '',
        strong ? 'font-semibold text-ink' : '',
        className,
      ].filter(Boolean).join(' ')}
      title={value}
    >
      {value}
    </span>
  );
}

export function TechnicalGroup({ title, children, className = '' }: { title: string; children: ReactNode; className?: string }) {
  return (
    <section className={['min-w-0 rounded-lg border border-border bg-white', className].filter(Boolean).join(' ')}>
      <header className="border-b border-border px-3 py-2">
        <h4 className="truncate text-sm font-semibold text-ink" title={title}>{title}</h4>
      </header>
      <div className="p-3">
        {children}
      </div>
    </section>
  );
}

export function TechnicalField({ label, value, mono = false, fieldKey }: { label: string; value: unknown; mono?: boolean; fieldKey?: string }) {
  return (
    <div className="grid min-w-0 grid-cols-[128px_minmax(0,1fr)] gap-3 border-b border-slate-100 py-2 last:border-b-0">
      <p className="truncate text-xs font-semibold uppercase tracking-wide text-slate-500" title={label}>{label}</p>
      <div className="min-w-0 text-sm text-ink">
        <TruncatedValue value={formatTechnicalValue(value, fieldKey)} mono={mono} />
      </div>
    </div>
  );
}

export function CompactFieldGrid({ entries }: { entries: Array<[string, unknown]> }) {
  return (
    <div className="grid gap-x-6 gap-y-1 md:grid-cols-2">
      {entries.map(([key, value]) => (
        <TechnicalField key={key} label={fieldLabel(key)} fieldKey={key} value={value} mono={isIdentifierKey(key)} />
      ))}
    </div>
  );
}

export function StatusTile({ label, value, help }: { label: string; value: ReactNode; help: string }) {
  return (
    <div className="rounded-lg border border-border bg-slate-50 p-3">
      <div className="mb-2 flex items-center gap-1.5">
        <p className="truncate text-xs font-semibold uppercase tracking-wide text-slate-500" title={label}>{label}</p>
        <HelpTip text={help} />
      </div>
      {value}
    </div>
  );
}

export function CompactRecord({ title, data, empty }: { title: string; data: Record<string, unknown> | null; empty: string }) {
  const entries = data ? prioritizedEntries(data).slice(0, 5) : [];

  return (
    <section className="overflow-hidden rounded-lg border border-border bg-surface shadow-sm">
      <PanelHeader title={title} />
      {entries.length > 0 ? (
        <dl className="grid gap-3 p-4 text-sm">
          {entries.map(([key, value]) => (
            <div key={key} className="min-w-0">
              <dt className="truncate text-xs font-semibold uppercase tracking-wide text-slate-500" title={fieldLabel(key)}>{fieldLabel(key)}</dt>
              <dd className="mt-1 min-w-0 text-ink">
                <TruncatedValue value={formatRecordValue(key, value)} />
              </dd>
            </div>
          ))}
        </dl>
      ) : (
        <p className="p-4 text-sm text-slate-600">{empty}</p>
      )}
    </section>
  );
}

export function RecordList({ title, items, empty }: { title: string; items: Record<string, unknown>[]; empty: string }) {
  return (
    <Section title={title} className="shadow-sm">
      {items.length > 0 ? (
        <div className="space-y-2">
          {items.slice(0, 5).map((item, index) => {
            const titleValue = formatRecordValue(
              item.job_type != null ? 'job_type' : item.operation != null ? 'operation' : item.error_code != null ? 'error_code' : 'action',
              item.job_type ?? item.operation ?? item.error_code ?? item.action ?? item.id ?? 'Registro',
            );

            return (
              <div key={String(item.id ?? index)} className="min-w-0 rounded-md border border-border bg-slate-50 px-3 py-2 text-sm">
                <TruncatedValue value={titleValue} strong />
                <TruncatedValue value={formatRecordSubtitle(item)} className="mt-1 text-xs text-slate-500" />
              </div>
            );
          })}
        </div>
      ) : (
        <p className="text-sm text-slate-600">{empty}</p>
      )}
    </Section>
  );
}
