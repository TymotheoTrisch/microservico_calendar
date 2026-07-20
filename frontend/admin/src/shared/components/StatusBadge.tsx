import { cn } from '../utils/cn';

const labels: Record<string, string> = {
  pending: 'Pendente',
  processing: 'Processando',
  queued: 'Na fila',
  running: 'Em execução',
  completed: 'Concluído',
  linked: 'Vinculado',
  updated: 'Atualizado',
  failed: 'Falhou',
  failed_repair: 'Reparo falhou',
  running_action: 'Ação em execução',
  reopened: 'Reaberto',
  ignored: 'Ignorado',
  open: 'Aberto',
  critical: 'Crítico',
  error: 'Erro',
  warning: 'Aviso',
  info: 'Info',
  retrying: 'Tentando novamente',
  deleted: 'Excluído',
  active: 'Ativo',
  expired: 'Expirado',
  revoked: 'Revogado',
  archived: 'Arquivado',
  enabled: 'Habilitado',
  disabled: 'Desabilitado',
  resolved: 'Resolvido',
  seen: 'Visto',
  conflict: 'Conflito',
  unresolved: 'Não resolvido',
  not_applicable: 'Não aplicável',
  operational: 'Operacional',
  attention: 'Atenção',
  ok: 'OK',
  degraded: 'Degradado',
  configured: 'Configurado',
  not_configured: 'Não configurado',
  valid: 'Válido',
  invalid: 'Inválido',
  diagnostic: 'Diagnóstico',
};

const tone: Record<string, string> = {
  failed: 'border-red-200 bg-red-50 text-red-700',
  failed_repair: 'border-red-200 bg-red-50 text-red-700',
  critical: 'border-red-200 bg-red-50 text-red-700',
  error: 'border-red-200 bg-red-50 text-red-700',
  conflict: 'border-red-200 bg-red-50 text-red-700',
  degraded: 'border-red-200 bg-red-50 text-red-700',
  warning: 'border-amber-200 bg-amber-50 text-amber-800',
  pending: 'border-amber-200 bg-amber-50 text-amber-800',
  running_action: 'border-blue-200 bg-blue-50 text-blue-700',
  processing: 'border-blue-200 bg-blue-50 text-blue-700',
  retrying: 'border-amber-200 bg-amber-50 text-amber-800',
  completed: 'border-emerald-200 bg-emerald-50 text-emerald-700',
  linked: 'border-emerald-200 bg-emerald-50 text-emerald-700',
  updated: 'border-emerald-200 bg-emerald-50 text-emerald-700',
  active: 'border-emerald-200 bg-emerald-50 text-emerald-700',
  ok: 'border-emerald-200 bg-emerald-50 text-emerald-700',
  configured: 'border-emerald-200 bg-emerald-50 text-emerald-700',
  valid: 'border-emerald-200 bg-emerald-50 text-emerald-700',
  resolved: 'border-emerald-200 bg-emerald-50 text-emerald-700',
  invalid: 'border-red-200 bg-red-50 text-red-700',
  diagnostic: 'border-amber-200 bg-amber-50 text-amber-800',
  seen: 'border-teal-200 bg-teal-50 text-teal-700',
  reopened: 'border-amber-200 bg-amber-50 text-amber-800',
  ignored: 'border-slate-200 bg-slate-100 text-slate-700',
  open: 'border-blue-200 bg-blue-50 text-blue-700',
  info: 'border-slate-200 bg-slate-50 text-slate-700',
  deleted: 'border-slate-200 bg-slate-100 text-slate-700',
  expired: 'border-slate-200 bg-slate-100 text-slate-700',
  revoked: 'border-slate-200 bg-slate-100 text-slate-700',
};

type StatusBadgeProps = {
  value: unknown;
  title?: string;
};

export function StatusBadge({ title, value }: StatusBadgeProps) {
  const raw = String(value ?? 'not_applicable');
  const key = raw.toLowerCase();

  return (
    <span
      className={cn('inline-flex rounded-md border px-2 py-1 text-xs font-medium', title ? 'cursor-help' : '', tone[key] ?? 'border-slate-200 bg-slate-50 text-slate-700')}
      title={title}
    >
      {labels[key] ?? raw}
    </span>
  );
}
