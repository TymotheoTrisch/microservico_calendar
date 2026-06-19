import { Filter, Search, X } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Button } from './ui/Button';

type DataListToolbarProps = {
  search: string;
  searchPlaceholder?: string;
  activeFiltersCount?: number;
  onSearchChange: (value: string) => void;
  onClearSearch?: () => void;
  onOpenFilters?: () => void;
  actions?: ReactNode;
};

export function DataListToolbar({
  search,
  searchPlaceholder = 'Buscar em todas as colunas...',
  activeFiltersCount = 0,
  onSearchChange,
  onClearSearch,
  onOpenFilters,
  actions,
}: DataListToolbarProps) {
  const [draftSearch, setDraftSearch] = useState(search);
  const onSearchChangeRef = useRef(onSearchChange);
  const searchError = draftSearch.length > 120 ? 'Use no máximo 120 caracteres.' : null;

  useEffect(() => setDraftSearch(search), [search]);
  useEffect(() => { onSearchChangeRef.current = onSearchChange; }, [onSearchChange]);
  useEffect(() => {
    if (searchError) return undefined;

    const timeout = window.setTimeout(() => onSearchChangeRef.current(draftSearch.trim()), 300);
    return () => window.clearTimeout(timeout);
  }, [draftSearch, searchError]);

  return (
    <section className="rounded-lg border border-border bg-surface p-3">
      <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <label className="flex w-full items-center gap-2 lg:max-w-xl">
          <span className="shrink-0 text-sm font-medium text-slate-600">Buscar</span>
          <span className="relative min-w-0 flex-1">
            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <input
              className={`admin-input !h-9 !pl-10 !pr-9 ${searchError ? 'border-red-300 focus:border-red-500 focus:ring-red-500/20' : ''}`}
              value={draftSearch}
              onChange={(event) => setDraftSearch(event.target.value)}
              placeholder={searchPlaceholder}
              aria-invalid={searchError ? true : undefined}
            />
            {draftSearch !== '' && onClearSearch ? (
              <button
                type="button"
                className="absolute right-2 top-1/2 -translate-y-1/2 rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-ink"
                aria-label="Limpar busca"
                onClick={() => {
                  setDraftSearch('');
                  onClearSearch();
                }}
              >
                <X className="h-4 w-4" />
              </button>
            ) : null}
          </span>
        </label>

        <div className="flex flex-wrap items-center gap-2 lg:justify-end">
          {onOpenFilters ? (
            <Button type="button" variant="secondary" className="h-9 px-3" onClick={onOpenFilters}>
              <Filter className="h-4 w-4" />
              Filtros
              {activeFiltersCount > 0 ? (
                <span className="rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-700">{activeFiltersCount}</span>
              ) : null}
            </Button>
          ) : null}
          {actions}
        </div>
      </div>
      {searchError ? <p className="mt-2 text-right text-xs font-medium text-red-700">{searchError}</p> : null}
    </section>
  );
}
