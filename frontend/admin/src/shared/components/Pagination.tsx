import { Button } from './ui/Button';

type PaginationProps = {
  page: number;
  lastPage: number;
  onPage: (page: number) => void;
  perPage?: number;
  total?: number;
  onPerPage?: (perPage: number) => void;
};

export function Pagination({ page, lastPage, onPage, perPage, total, onPerPage }: PaginationProps) {
  return (
    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-3">
      <div className="flex items-center gap-2 text-sm text-slate-600">
        {total !== undefined ? <span>{total} registros</span> : null}
        {onPerPage ? (
          <label className="flex items-center gap-2">
            Linhas
            <select className="h-8 rounded border border-border bg-white px-2" value={perPage ?? 25} onChange={(event) => onPerPage(Number(event.target.value))}>
              {[15, 25, 50, 100].map((value) => <option key={value} value={value}>{value}</option>)}
            </select>
          </label>
        ) : null}
      </div>
      <div className="flex items-center gap-2">
        <Button className="h-8" variant="secondary" disabled={page <= 1} onClick={() => onPage(page - 1)}>Anterior</Button>
        <span className="text-sm text-slate-600">Página {page} de {lastPage}</span>
        <Button className="h-8" variant="secondary" disabled={page >= lastPage} onClick={() => onPage(page + 1)}>Próxima</Button>
      </div>
    </div>
  );
}
