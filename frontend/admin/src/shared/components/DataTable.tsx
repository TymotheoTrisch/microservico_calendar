import type { ReactNode } from 'react';
import { Card } from './ui/Card';

type DataTableColumn<T> = {
  key: string;
  header: string;
  render: (item: T) => ReactNode;
};

type DataTableProps<T> = {
  items: T[];
  columns: Array<DataTableColumn<T>>;
  emptyMessage: string;
};

export function DataTable<T>({ items, columns, emptyMessage }: DataTableProps<T>) {
  if (items.length === 0) {
    return <Card className="text-sm text-slate-600">{emptyMessage}</Card>;
  }

  return (
    <div className="overflow-hidden rounded-md border border-border bg-surface">
      <div className="overflow-x-auto">
        <table className="min-w-full divide-y divide-border text-sm">
          <thead className="bg-muted text-left text-xs font-semibold uppercase text-slate-600">
            <tr>
              {columns.map((column) => (
                <th key={column.key} className="px-4 py-3">
                  {column.header}
                </th>
              ))}
            </tr>
          </thead>
          <tbody className="divide-y divide-border">
            {items.map((item, index) => (
              <tr key={index} className="align-top">
                {columns.map((column) => (
                  <td key={column.key} className="max-w-md break-words px-4 py-3">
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
