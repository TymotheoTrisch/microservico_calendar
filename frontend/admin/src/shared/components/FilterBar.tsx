import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Search, SlidersHorizontal, X } from 'lucide-react';
import { Button } from './ui/Button';

type FilterBarProps = {
  search?: string;
  onSearchChange: (value: string) => void;
  onClear: () => void;
  children?: ReactNode;
};

export function FilterBar({ search, onSearchChange, onClear, children }: FilterBarProps) {
  const [draftSearch, setDraftSearch] = useState(search ?? '');
  const onSearchChangeRef = useRef(onSearchChange);

  useEffect(() => setDraftSearch(search ?? ''), [search]);
  useEffect(() => { onSearchChangeRef.current = onSearchChange; }, [onSearchChange]);
  useEffect(() => {
    const timeout = window.setTimeout(() => onSearchChangeRef.current(draftSearch), 300);
    return () => window.clearTimeout(timeout);
  }, [draftSearch]);

  return (
    <section className="rounded-lg border border-border bg-surface p-3">
      <div className="mb-2 flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-slate-500">
        <SlidersHorizontal className="h-3.5 w-3.5" />
        Filtros
        <span className="font-normal normal-case tracking-normal">Busca parcial em qualquer parte do texto</span>
      </div>
      <div className="grid gap-3 md:grid-cols-[minmax(0,1fr)_auto]">
        <div className="relative">
          <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
          <input className="admin-input !pl-10" value={draftSearch} onChange={(event) => setDraftSearch(event.target.value)} placeholder="Pesquisar por parte do texto..." />
        </div>
        <Button type="button" variant="secondary" onClick={() => { setDraftSearch(''); onClear(); }}>
          <X className="h-4 w-4" />
          Limpar filtros
        </Button>
      </div>
      {children ? <div className="mt-3 grid gap-3 md:grid-cols-3">{children}</div> : null}
    </section>
  );
}
