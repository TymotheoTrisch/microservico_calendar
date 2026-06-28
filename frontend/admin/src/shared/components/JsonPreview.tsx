import { useState } from 'react';
import { ChevronDown, ChevronRight } from 'lucide-react';
import { Button } from './ui/Button';
import { formatOperationalDateTime } from '../formatters/dateTime';

type JsonPreviewProps = {
  title: string;
  data: unknown;
  defaultOpen?: boolean;
  layout?: 'grid' | 'rows';
  raw?: boolean;
};

export function JsonPreview({ title, data, defaultOpen = false, layout = 'grid', raw = false }: JsonPreviewProps) {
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
        <div className="max-h-[32rem] overflow-auto p-4">
          {raw ? <RawJson value={data} /> : <StructuredValue value={data} layout={layout} />}
        </div>
      ) : null}
    </section>
  );
}

function RawJson({ value }: { value: unknown }) {
  return (
    <pre className="whitespace-pre-wrap break-words rounded-md bg-slate-950 p-4 font-mono text-xs leading-relaxed text-slate-50">
      {JSON.stringify(value ?? null, null, 2)}
    </pre>
  );
}

function StructuredValue({ value, depth = 0, layout = 'grid' }: { value: unknown; depth?: number; layout?: 'grid' | 'rows' }) {
  if (value === null || value === undefined || value === '') return <span className="text-slate-400">-</span>;
  if (typeof value === 'boolean') return <span>{value ? 'Sim' : 'Não'}</span>;
  if (typeof value !== 'object') return <TruncatedValue value={formatValue(value)} />;

  if (Array.isArray(value)) {
    if (value.length === 0) return <span className="text-slate-400">Nenhum item</span>;
    return <div className="space-y-2">{value.map((item, index) => <div key={index} className="rounded border border-border bg-slate-50 p-2"><StructuredValue value={item} depth={depth + 1} /></div>)}</div>;
  }

  const entries = Object.entries(value as Record<string, unknown>);
  if (depth === 0 && layout === 'rows') {
    return (
      <dl className="divide-y divide-border">
        {entries.map(([key, item]) => (
          <div key={key} className="grid min-w-0 gap-1 py-3 first:pt-0 last:pb-0 sm:grid-cols-[12rem_minmax(0,1fr)] sm:gap-5">
            <dt className="text-xs font-semibold uppercase tracking-wide text-slate-500">{fieldLabel(key)}</dt>
            <dd className="min-w-0 text-sm text-ink">
              <StructuredValue value={item} depth={depth + 1} />
            </dd>
          </div>
        ))}
      </dl>
    );
  }

  return (
    <dl className={depth === 0 ? 'grid gap-x-6 gap-y-3 sm:grid-cols-2' : 'grid gap-2'}>
      {entries.map(([key, item]) => (
        <div key={key} className={typeof item === 'object' && item !== null ? 'min-w-0 sm:col-span-2' : 'min-w-0'}>
          <dt className="truncate text-xs font-semibold uppercase tracking-wide text-slate-500" title={fieldLabel(key)}>{fieldLabel(key)}</dt>
          <dd className="mt-1 min-w-0 text-sm text-ink"><StructuredValue value={item} depth={depth + 1} /></dd>
        </div>
      ))}
    </dl>
  );
}

function TruncatedValue({ value }: { value: string }) {
  return (
    <span className="block max-w-full truncate" title={value}>
      {value}
    </span>
  );
}

function formatValue(value: unknown): string {
  const text = String(value);
  return /^\d{4}-\d{2}-\d{2}T/.test(text) ? formatOperationalDateTime(text) : text;
}

function humanize(value: string): string {
  return value.replace(/_/g, ' ').replace(/\b\w/g, (letter: string) => letter.toUpperCase());
}

function fieldLabel(key: string): string {
  const labels: Record<string, string> = {
    id: 'ID',
    identification: 'Identificação',
    diagnostic: 'Diagnóstico',
    recommended_handling: 'Tratamento recomendado',
    timestamps: 'Datas',
    evidence: 'Evidência',
    related_records: 'Registros relacionados',
    additional_data: 'Outros dados',
    repair_policy: 'Política de reparo',
    manual_review: 'Revisão manual',
    reason: 'Motivo',
    code: 'Código',
    finding_code: 'Código do aviso',
    severity: 'Severidade',
    message: 'Mensagem',
    recommended_action: 'Ação recomendada',
    auto_repairable: 'Reparo automático disponível',
    safe_to_run: 'Execução automática segura',
    detected_at: 'Detectado em',
    resolved_at: 'Resolvido em',
    latest_job: 'Último trabalho',
    links: 'Links',
    event: 'Evento relacionado',
    account: 'Conta relacionada',
    calendar_account_id: 'Conta Outlook',
    calendar_event_id: 'Evento',
    event_id: 'Evento',
    owner_email: 'Responsável',
    source_system: 'Origem',
    starts_at: 'Início',
    ends_at: 'Fim',
    timezone: 'Fuso horário',
    status: 'Status',
    provider: 'Provedor',
    provider_event_id: 'Evento no provedor',
    link_status: 'Status do vínculo',
    job_type: 'Tipo do trabalho',
    operation: 'Operação',
    operation_type: 'Tipo da operação',
    queue: 'Fila',
    attempts: 'Tentativas',
    error_code: 'Código do erro',
    error_message: 'Mensagem do erro',
    retryable: 'Permite nova tentativa',
    payload: 'Payload técnico',
    metadata: 'Metadados',
    created_at: 'Criado em',
    updated_at: 'Atualizado em',
    started_at: 'Iniciado em',
    completed_at: 'Concluído em',
    occurred_at: 'Ocorrido em',
    last_synced_at: 'Última sincronização',
    last_attempted_at: 'Última tentativa',
    last_success_at: 'Último sucesso',
    state: 'Estado',
    operation_state: 'Estado da operação',
    graph_link_status: 'Status do vínculo Graph',
    operation_job_status: 'Status do trabalho da operação',
    operation_error_code: 'Erro da operação',
    operation_retryable: 'Operação permite nova tentativa',
    operation_last_attempted_at: 'Última tentativa da operação',
  };

  return labels[key] ?? humanize(key);
}
