import { KeyRound, Pencil, Power } from 'lucide-react';
import { Button } from '../../shared/components/ui/Button';
import { DataTable } from '../../shared/components/DataTable';
import { Pagination } from '../../shared/components/Pagination';
import { StatusBadge } from '../../shared/components/StatusBadge';
import type { AdminCollectionPage, AdminConsumer, AdminListFilters } from '../../types/admin';
import { accessLabel, formatSource } from './consumerFormatters';
import { GrantSummary } from './ConsumerGrantsEditor';

export function ConsumersTable({
  data,
  filters,
  items,
  onEdit,
  onCredentials,
  onStatusChange,
  onPage,
  onPerPage,
  statusPending,
}: {
  data: AdminCollectionPage<AdminConsumer>;
  filters: AdminListFilters;
  items: AdminConsumer[];
  onEdit: (id: string) => void;
  onCredentials: (id: string) => void;
  onStatusChange: (consumer: AdminConsumer, enabled: boolean) => void;
  onPage: (page: number) => void;
  onPerPage: (perPage: number) => void;
  statusPending: boolean;
}) {
  return (
    <>
      <DataTable
        items={items}
        emptyMessage="Nenhum consumer encontrado para os filtros atuais."
        rowKey={(item) => item.id}
        columns={[
          {
            key: 'consumer',
            header: 'Consumer',
            sortValue: (item) => item.consumer_id,
            render: (item) => (
              <div className="min-w-64">
                <div className="flex flex-wrap items-center gap-2">
                  <p className="font-semibold text-ink">{item.consumer_id}</p>
                  <StatusBadge value={item.enabled ? 'enabled' : 'disabled'} />
                </div>
                <p className="mt-1 text-xs text-slate-500">{formatSource(item.source_system)}</p>
                <p className="mt-2 line-clamp-2 text-xs text-slate-500">{item.description || 'Sem descrição.'}</p>
              </div>
            ),
          },
          {
            key: 'identity',
            header: 'Identidade',
            sortValue: (item) => item.display_name,
            render: (item) => (
              <div className="min-w-56">
                <p className="font-medium text-ink">{item.display_name}</p>
                <p className="mt-1 truncate font-mono text-xs text-slate-500" title={item.entra_app_id}>{item.entra_app_id}</p>
              </div>
            ),
          },
          {
            key: 'access',
            header: 'Alcance',
            sortValue: (item) => item.allow_all_accounts ? 1 : 0,
            render: (item) => (
              <div className="min-w-48">
                <p className="font-medium text-ink">{accessLabel(item)}</p>
                <p className="mt-1 text-xs text-slate-500">{item.allow_all_accounts ? 'Ignora grants de recurso' : `${item.grants.length} grant(s) configurado(s)`}</p>
              </div>
            ),
          },
          {
            key: 'permissions',
            header: 'Permissões',
            sortValue: (item) => item.scopes.length + item.operations.length,
            render: (item) => (
              <div className="min-w-48 text-sm">
                <p><span className="font-semibold text-ink">{item.scopes.length}</span> scopes</p>
                <p className="mt-1 text-slate-500"><span className="font-semibold text-ink">{item.operations.length}</span> operações</p>
              </div>
            ),
          },
          {
            key: 'grants',
            header: 'Grants',
            sortValue: (item) => item.grants.length,
            render: (item) => <GrantSummary grants={item.grants} allowAll={item.allow_all_accounts} />,
          },
          {
            key: 'actions',
            header: 'Ações',
            sortable: false,
            render: (item) => (
              <div className="flex flex-wrap gap-2">
                <Button className="h-8 px-3" type="button" variant="secondary" onClick={() => onEdit(item.id)}>
                  <Pencil className="h-4 w-4" />
                  Editar
                </Button>
                <Button className="h-8 px-3" type="button" variant="secondary" onClick={() => onCredentials(item.id)}>
                  <KeyRound className="h-4 w-4" />
                  Credenciais
                </Button>
                <Button
                  className="h-8 px-3"
                  type="button"
                  variant="secondary"
                  disabled={statusPending}
                  onClick={() => onStatusChange(item, !item.enabled)}
                >
                  <Power className="h-4 w-4" />
                  {item.enabled ? 'Desativar' : 'Ativar'}
                </Button>
              </div>
            ),
          },
        ]}
      />
      <Pagination
        page={data.pagination?.page ?? 1}
        lastPage={data.pagination?.last_page ?? 1}
        perPage={data.pagination?.per_page ?? filters.per_page}
        total={data.pagination?.total}
        onPage={onPage}
        onPerPage={onPerPage}
      />
    </>
  );
}
