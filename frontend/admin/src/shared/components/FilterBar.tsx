import type { ReactNode } from 'react';
import { Button } from './ui/Button';

type FilterBarProps = {
  search?: string;
  onSearchChange: (value: string) => void;
  onClear: () => void;
  children?: ReactNode;
};

export function FilterBar({ search, onSearchChange, onClear, children }: FilterBarProps) {
  return (
    <div className="rounded-md border border-border bg-surface p-4">
      <div className="grid gap-3 md:grid-cols-[minmax(0,1fr)_auto]">
        <input
          className="h-10 rounded-md border border-border px-3 text-sm outline-none focus:border-accent"
          value={search ?? ''}
          onChange={(event) => onSearchChange(event.target.value)}
          placeholder="Pesquisar"
        />
        <Button type="button" variant="secondary" onClick={onClear}>
          Limpar filtros
        </Button>
      </div>
      {children ? <div className="mt-3 grid gap-3 md:grid-cols-3">{children}</div> : null}
    </div>
  );
}
