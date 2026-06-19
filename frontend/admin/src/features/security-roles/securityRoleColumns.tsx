import { Edit3, Power } from 'lucide-react';
import type { DataTableColumn } from '../../shared/components/DataTable';
import { StatusBadge } from '../../shared/components/StatusBadge';
import { Button } from '../../shared/components/ui/Button';
import type { AdminCalendarAccessProfile } from '../../types/admin';
import { scopeSummary } from './securityRoleFormatters';

export function securityRoleColumns(
  statusPending: boolean,
  onEdit: (profile: AdminCalendarAccessProfile) => void,
  onStatusChange: (profile: AdminCalendarAccessProfile, enabled: boolean) => void,
): Array<DataTableColumn<AdminCalendarAccessProfile>> {
  return [
    {
      key: 'name',
      header: 'Perfil',
      sortValue: (item) => item.name,
      render: (item) => (
        <div className="space-y-1">
          <div className="flex flex-wrap items-center gap-2">
            <span className="font-medium text-ink">{item.name || '-'}</span>
            <StatusBadge value={item.enabled === false ? 'disabled' : 'enabled'} />
          </div>
          <p className="font-mono text-xs text-slate-500">{item.code}</p>
        </div>
      ),
    },
    {
      key: 'scope',
      header: 'Escopo',
      sortValue: (item) => scopeSummary(item),
      render: (item) => <span className="text-sm text-slate-700">{scopeSummary(item)}</span>,
    },
    {
      key: 'accounts_count',
      header: 'Uso',
      sortValue: (item) => item.accounts_count ?? 0,
      render: (item) => (
        <div>
          <p className="font-medium text-ink">{item.accounts_count ?? 0} contas</p>
          {item.disabled_at ? <p className="text-xs text-slate-500">Desativado</p> : null}
        </div>
      ),
    },
    {
      key: 'description',
      header: 'Descricao',
      sortValue: (item) => item.description ?? '',
      render: (item) => <span className="text-sm text-slate-700">{item.description || '-'}</span>,
    },
    {
      key: 'actions',
      header: '',
      className: 'w-56',
      render: (item) => (
        <div className="flex flex-wrap justify-end gap-2">
          <Button type="button" variant="secondary" className="h-8 px-3" onClick={() => onEdit(item)}>
            <Edit3 className="h-4 w-4" />
            Editar
          </Button>
          {item.enabled === false ? (
            <Button type="button" variant="secondary" className="h-8 px-3" disabled={statusPending} onClick={() => onStatusChange(item, true)}>
              <Power className="h-4 w-4" />
              Ativar
            </Button>
          ) : (
            <Button
              type="button"
              variant="secondary"
              className="h-8 px-3"
              disabled={statusPending || Number(item.accounts_count ?? 0) > 0}
              title={Number(item.accounts_count ?? 0) > 0 ? 'Remova as contas deste perfil antes de desativar.' : undefined}
              onClick={() => onStatusChange(item, false)}
            >
              <Power className="h-4 w-4" />
              Desativar
            </Button>
          )}
        </div>
      ),
    },
  ];
}
