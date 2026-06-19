import { Link } from 'react-router-dom';
import { Button } from '../../shared/components/ui/Button';
import { DataTable } from '../../shared/components/DataTable';
import { StatusBadge } from '../../shared/components/StatusBadge';
import { entityLink, formatDate, formatDuration, formatEntityType, formatOperation, formatProvider, formatSource, numberValue, text } from './auditLogFormatters';
import type { AuditRecord } from './auditLogTypes';

type AuditLogsTableProps = {
  items: AuditRecord[];
  onOpenDetails: (item: AuditRecord) => void;
};

export function AuditLogsTable({ items, onOpenDetails }: AuditLogsTableProps) {
  return (
    <DataTable
      items={items}
      emptyMessage="Nenhum log de auditoria encontrado para os filtros atuais."
      rowKey={(item, index) => text(item.id) || String(index)}
      columns={[
        {
          key: 'time',
          header: 'Data',
          sortValue: (item) => text(item.created_at),
          render: (item) => <span className="whitespace-nowrap">{formatDate(item.created_at)}</span>,
        },
        {
          key: 'operation',
          header: 'Operação',
          sortValue: (item) => text(item.operation_type),
          render: (item) => (
            <div className="min-w-56">
              <p className="font-medium text-ink">{formatOperation(item.operation_type)}</p>
              <p className="mt-1 text-xs text-slate-500">{formatSource(item.source_system)} · {formatProvider(item.provider)}</p>
              {item.error_code ? <p className="mt-1 text-xs font-medium text-red-700">{text(item.error_code)}</p> : null}
            </div>
          ),
        },
        {
          key: 'entity',
          header: 'Entidade',
          sortValue: (item) => `${text(item.entity_type)} ${text(item.entity_id)}`,
          render: (item) => <EntityReference item={item} />,
        },
        {
          key: 'status',
          header: 'Status',
          sortValue: (item) => text(item.status),
          render: (item) => <StatusBadge value={item.status} />,
        },
        {
          key: 'duration',
          header: 'Duração',
          sortValue: (item) => numberValue(item.duration_ms),
          render: (item) => (
            <div className="min-w-28">
              <p className={item.duration_ms == null ? 'text-slate-500' : 'font-medium text-ink'}>{formatDuration(item.duration_ms)}</p>
              {item.duration_ms == null ? <p className="mt-1 text-xs text-slate-400">Não registrada</p> : null}
            </div>
          ),
        },
        {
          key: 'trace',
          header: 'Rastreamento',
          sortValue: (item) => text(item.request_id),
          render: (item) => (
            <div className="min-w-56 space-y-1 font-mono text-xs">
              <TraceLine label="Requisição" value={item.request_id} />
              <TraceLine label="Correlação" value={item.correlation_id} />
            </div>
          ),
        },
        {
          key: 'actions',
          header: 'Ações',
          sortable: false,
          render: (item) => (
            <Button className="h-8 px-3" type="button" variant="secondary" onClick={() => onOpenDetails(item)}>
              Detalhes
            </Button>
          ),
        },
      ]}
    />
  );
}

function EntityReference({ item }: { item: AuditRecord }) {
  const id = text(item.entity_id);
  const type = text(item.entity_type);
  const link = entityLink(type, id);

  return (
    <div className="min-w-60">
      <p className="font-medium text-ink">{formatEntityType(type)}</p>
      {link ? (
        <Link className="mt-1 block truncate font-mono text-xs text-accent hover:underline" title={id} to={link}>{id}</Link>
      ) : (
        <p className="mt-1 truncate font-mono text-xs text-slate-500" title={id}>{id || 'Sem identificador'}</p>
      )}
    </div>
  );
}

function TraceLine({ label, value }: { label: string; value: unknown }) {
  const content = text(value) || '-';
  return <p className="truncate text-slate-500" title={`${label}: ${content}`}><span className="font-sans font-medium text-slate-600">{label}:</span> {content}</p>;
}
