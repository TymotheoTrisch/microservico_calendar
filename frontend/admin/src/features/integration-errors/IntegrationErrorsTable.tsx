import { Link } from 'react-router-dom';
import { Button } from '../../shared/components/ui/Button';
import { DataTable } from '../../shared/components/DataTable';
import { StatusBadge } from '../../shared/components/StatusBadge';
import {
  entitySortValue,
  formatDate,
  formatEntityType,
  formatOperation,
  formatProvider,
  formatSource,
  relatedAccount,
  resolutionStatus,
  text,
} from './integrationErrorFormatters';
import type { IntegrationErrorRecord } from './integrationErrorTypes';

type IntegrationErrorsTableProps = {
  items: IntegrationErrorRecord[];
  resolving: boolean;
  onOpenDetails: (item: IntegrationErrorRecord) => void;
  onResolve: (id: string) => void;
};

export function IntegrationErrorsTable({ items, resolving, onOpenDetails, onResolve }: IntegrationErrorsTableProps) {
  return (
    <DataTable
      items={items}
      emptyMessage="Nenhum erro de integração encontrado para os filtros atuais."
      rowKey={(item, index) => text(item.id) || String(index)}
      columns={[
        {
          key: 'error',
          header: 'Erro',
          sortValue: (item) => text(item.error_code),
          render: (item) => (
            <button type="button" className="min-w-72 text-left" onClick={() => onOpenDetails(item)}>
              <div className="flex flex-wrap items-center gap-2">
                <StatusBadge value={resolutionStatus(item)} />
                <StatusBadge value={item.retryable ? 'retrying' : 'not_applicable'} />
              </div>
              <p className="mt-2 font-semibold text-red-700 hover:underline">{text(item.error_code) || 'Erro sem código'}</p>
              <p className="mt-1 line-clamp-2 max-w-96 text-sm text-slate-600">{text(item.error_message) || 'Sem mensagem detalhada.'}</p>
            </button>
          ),
        },
        {
          key: 'operation',
          header: 'Operação',
          sortValue: (item) => text(item.operation_type),
          render: (item) => (
            <div className="min-w-52">
              <p className="font-medium text-ink">{formatOperation(item.operation_type)}</p>
              <p className="mt-1 text-xs text-slate-500">{formatSource(item.source_system)} · {formatProvider(item.provider)}</p>
            </div>
          ),
        },
        {
          key: 'entity',
          header: 'Entidade afetada',
          sortValue: (item) => entitySortValue(item),
          render: (item) => <EntityReference item={item} />,
        },
        {
          key: 'occurred',
          header: 'Ocorrência',
          sortValue: (item) => text(item.occurred_at),
          render: (item) => (
            <div className="min-w-44 text-sm">
              <p className="font-medium text-ink">{formatDate(item.occurred_at)}</p>
              <p className="mt-1 text-xs text-slate-500">Visto: {formatDate(item.resolved_at)}</p>
            </div>
          ),
        },
        {
          key: 'actions',
          header: 'Ações',
          sortable: false,
          render: (item) => (
            <div className="flex flex-wrap gap-2">
              <Button className="h-8 px-3" type="button" variant="secondary" onClick={() => onOpenDetails(item)}>Detalhes</Button>
              {!item.resolved_at ? (
                <Button
                  className="h-8 px-3"
                  type="button"
                  disabled={resolving}
                  onClick={() => onResolve(text(item.id))}
                >
                  Visto
                </Button>
              ) : null}
            </div>
          ),
        },
      ]}
    />
  );
}

function EntityReference({ item }: { item: IntegrationErrorRecord }) {
  const id = text(item.entity_id);
  const type = text(item.entity_type);
  const link = type === 'calendar_event' && id ? `/admin/events/${id}` : type === 'sync_job' && id ? `/admin/jobs/${id}` : null;
  const account = relatedAccount(item);

  if (type === 'calendar_account' && account) {
    return (
      <div className="min-w-56">
        <p className="font-medium text-ink">{account.display_name || account.owner_email || 'Conta Outlook'}</p>
        {account.display_name && account.owner_email ? <p className="mt-1 truncate text-xs text-slate-500" title={account.owner_email}>{account.owner_email}</p> : null}
        <p className="mt-1 text-xs text-slate-500">Conta geral da plataforma</p>
      </div>
    );
  }

  return (
    <div className="min-w-56">
      <p className="font-medium text-ink">{formatEntityType(type)}</p>
      {link ? <Link className="mt-1 block truncate font-mono text-xs text-accent hover:underline" title={id} to={link}>{id}</Link> : <p className="mt-1 truncate font-mono text-xs text-slate-500" title={id}>{id || '-'}</p>}
    </div>
  );
}
