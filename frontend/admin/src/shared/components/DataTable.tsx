import { useMemo, useState, type ReactNode } from 'react';
import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';
import { sortTableItems } from '../utils/tableSort';

export type DataTableColumn<T> = {
  key: string;
  header: string;
  render: (item: T) => ReactNode;
  sortable?: boolean;
  sortKey?: string;
  sortValue?: (item: T) => string | number | null | undefined;
  className?: string;
};

export type DataTableSort = {
  key: string;
  direction: 'asc' | 'desc';
};

type DataTableProps<T> = {
  items: T[];
  columns: Array<DataTableColumn<T>>;
  emptyMessage: string;
  rowKey?: (item: T, index: number) => string;
  sort?: DataTableSort | null;
  onSortChange?: (sort: DataTableSort) => void;
};

export function DataTable<T>({ items, columns, emptyMessage, rowKey, sort, onSortChange }: DataTableProps<T>) {
  const [localSort, setLocalSort] = useState<{ key: string; direction: 'asc' | 'desc' } | null>(null);
  const isControlledSort = onSortChange !== undefined;
  const effectiveSort = isControlledSort ? sort ?? null : localSort;
  const activeSort = effectiveSort?.key;
  const activeDirection = effectiveSort?.direction ?? 'asc';
  const displayedItems = useMemo(() => {
    if (isControlledSort || !localSort) return items;
    const column = columns.find((item) => item.key === localSort.key);
    if (!column) return items;

    return sortTableItems(items, (item) => column.sortValue?.(item) ?? (item as unknown as Record<string, unknown>)[column.key] as string | number | null | undefined, localSort.direction);
  }, [columns, isControlledSort, items, localSort]);

  if (items.length === 0) {
    return <div className="rounded-lg border border-dashed border-border bg-surface px-4 py-10 text-center text-sm text-slate-600">{emptyMessage}</div>;
  }

  return (
    <div className="overflow-hidden rounded-lg border border-border bg-surface">
      <div className="overflow-x-auto">
        <table className="min-w-full divide-y divide-border text-sm">
          <thead className="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
            <tr>
              {columns.map((column) => (
                <th key={column.key} className={`whitespace-nowrap px-3 py-2.5 ${column.className ?? ''}`}>
                  {column.sortable === true || column.sortValue || column.sortKey ? (
                    <button type="button" className="inline-flex items-center gap-1 hover:text-ink" onClick={() => {
                      const sortKey = column.sortKey ?? column.key;
                      const nextDirection: DataTableSort['direction'] = activeSort === sortKey && activeDirection === 'asc' ? 'desc' : 'asc';
                      const nextSort = { key: sortKey, direction: nextDirection };

                      if (isControlledSort) {
                        onSortChange(nextSort);
                      } else {
                        setLocalSort(nextSort);
                      }
                    }}>
                      {column.header}
                      {activeSort !== (column.sortKey ?? column.key) ? <ArrowUpDown className="h-3.5 w-3.5" /> : activeDirection === 'asc' ? <ArrowUp className="h-3.5 w-3.5" /> : <ArrowDown className="h-3.5 w-3.5" />}
                    </button>
                  ) : column.header}
                </th>
              ))}
            </tr>
          </thead>
          <tbody className="divide-y divide-border">
            {displayedItems.map((item, index) => (
              <tr key={rowKey?.(item, index) ?? index} className="align-top transition-colors hover:bg-slate-50/70">
                {columns.map((column) => (
                  <td key={column.key} className={`max-w-md break-words px-3 py-2.5 ${column.className ?? ''}`}>
                    {column.render(item)}
                  </td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}
