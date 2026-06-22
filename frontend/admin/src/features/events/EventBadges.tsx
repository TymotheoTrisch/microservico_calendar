import { cn } from '../../shared/utils/cn';

type BadgeProps = {
  value: string | null | undefined;
};

const tones: Record<string, string> = {
  active: 'bg-emerald-50 text-emerald-800 ring-emerald-200',
  cancelled: 'bg-slate-100 text-slate-700 ring-slate-200',
  linked: 'bg-emerald-50 text-emerald-800 ring-emerald-200',
  updated: 'bg-emerald-50 text-emerald-800 ring-emerald-200',
  pending: 'bg-amber-50 text-amber-800 ring-amber-200',
  processing: 'bg-sky-50 text-sky-800 ring-sky-200',
  failed: 'bg-red-50 text-red-800 ring-red-200',
  retrying: 'bg-orange-50 text-orange-800 ring-orange-200',
  deleted: 'bg-slate-100 text-slate-700 ring-slate-200',
  calendar_global: 'bg-teal-50 text-teal-800 ring-teal-200',
  home_office: 'bg-indigo-50 text-indigo-800 ring-indigo-200',
  microsoft_graph: 'bg-violet-50 text-violet-800 ring-violet-200',
};

const labels: Record<string, string> = {
  active: 'Ativo',
  cancelled: 'Cancelado',
  linked: 'Vinculado',
  updated: 'Atualizado',
  pending: 'Pendente',
  processing: 'Processando',
  failed: 'Falhou',
  retrying: 'Tentando novamente',
  deleted: 'Excluído',
  not_applicable: 'Não aplicável',
  calendar_global: 'Calendar Global',
  home_office: 'Home Office',
  microsoft_graph: 'Microsoft Graph',
  operation: 'Operação',
  publication: 'Publicação',
  source: 'Origem',
  status: 'Status',
};

export function EventStatusBadge({ value }: BadgeProps) {
  return <Badge value={value} fallback="status" />;
}

export function PublicationStateBadge({ value }: BadgeProps) {
  return <Badge value={value} fallback="publication" />;
}

export function OperationStateBadge({ value }: BadgeProps) {
  return <Badge value={value} fallback="operation" />;
}

export function SourceSystemBadge({ value }: BadgeProps) {
  return <Badge value={value} fallback="source" />;
}

function Badge({ value, fallback }: BadgeProps & { fallback: string }) {
  const raw = value || fallback;
  const label = labels[raw] ?? raw;

  return (
    <span
      className={cn(
        'inline-flex max-w-full items-center rounded px-2 py-1 text-xs font-medium ring-1 ring-inset',
        tones[raw] ?? 'bg-slate-50 text-slate-700 ring-slate-200',
      )}
      title={raw !== label ? raw : undefined}
    >
      <span className="truncate">{label}</span>
    </span>
  );
}
