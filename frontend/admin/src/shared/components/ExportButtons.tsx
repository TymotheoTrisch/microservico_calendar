import { Download } from 'lucide-react';
import { Button } from './ui/Button';

type ExportValue = string | number | boolean | null | undefined;

export type ExportColumn<T> = {
  key: string;
  header: string;
  value: (item: T) => ExportValue;
};

export function ExportButtons<T>({ items, columns, fileName }: { items: T[]; columns: ExportColumn<T>[]; fileName: string }) {
  return (
    <div className="flex items-center gap-2">
      <Button type="button" variant="secondary" className="h-9 px-3" disabled={items.length === 0} onClick={() => exportCsv(items, columns, fileName)}>
        <Download className="h-4 w-4" />
        CSV
      </Button>
      <Button type="button" variant="secondary" className="h-9 px-3" disabled={items.length === 0} onClick={() => exportExcel(items, columns, fileName)}>
        <Download className="h-4 w-4" />
        Excel
      </Button>
    </div>
  );
}

function exportCsv<T>(items: T[], columns: ExportColumn<T>[], fileName: string) {
  const rows = [
    columns.map((column) => csvCell(column.header)).join(';'),
    ...items.map((item) => columns.map((column) => csvCell(column.value(item))).join(';')),
  ];
  download(`\ufeff${rows.join('\r\n')}`, `${fileName}.csv`, 'text/csv;charset=utf-8');
}

function exportExcel<T>(items: T[], columns: ExportColumn<T>[], fileName: string) {
  const header = columns.map((column) => `<th>${html(column.header)}</th>`).join('');
  const rows = items.map((item) => `<tr>${columns.map((column) => `<td>${html(column.value(item))}</td>`).join('')}</tr>`).join('');
  download(`\ufeff<html><body><table><thead><tr>${header}</tr></thead><tbody>${rows}</tbody></table></body></html>`, `${fileName}.xls`, 'application/vnd.ms-excel;charset=utf-8');
}

function csvCell(value: ExportValue): string {
  return `"${String(value ?? '').replace(/"/g, '""')}"`;
}

function html(value: ExportValue): string {
  return String(value ?? '').replace(/[&<>"']/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[character] ?? character);
}

function download(content: string, fileName: string, type: string) {
  const url = URL.createObjectURL(new Blob([content], { type }));
  const anchor = document.createElement('a');
  anchor.href = url;
  anchor.download = fileName;
  anchor.click();
  URL.revokeObjectURL(url);
}
