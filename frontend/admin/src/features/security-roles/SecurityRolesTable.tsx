import { DataTable, type DataTableSort } from '../../shared/components/DataTable';
import type { AdminCalendarAccessProfile } from '../../types/admin';
import { securityRoleColumns } from './securityRoleColumns';

type SecurityRolesTableProps = {
  items: AdminCalendarAccessProfile[];
  sort: DataTableSort;
  statusPending: boolean;
  onEdit: (profile: AdminCalendarAccessProfile) => void;
  onSortChange: (sort: DataTableSort) => void;
  onStatusChange: (profile: AdminCalendarAccessProfile, enabled: boolean) => void;
};

export function SecurityRolesTable({ items, sort, statusPending, onEdit, onSortChange, onStatusChange }: SecurityRolesTableProps) {
  return (
    <DataTable
      items={items}
      rowKey={(item) => String(item.id ?? item.code)}
      emptyMessage="Nenhum perfil de calendario encontrado."
      columns={securityRoleColumns(statusPending, onEdit, onStatusChange)}
      sort={sort}
      onSortChange={onSortChange}
    />
  );
}
