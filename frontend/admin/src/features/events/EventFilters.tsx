import type { FormEvent, ReactNode } from 'react';
import { Search } from 'lucide-react';
import type { AdminEventListFilters } from '../../types/admin';
import { Button } from '../../shared/components/ui/Button';
import { Card } from '../../shared/components/ui/Card';

type EventFiltersProps = {
  filters: AdminEventListFilters;
  onChange: (filters: AdminEventListFilters) => void;
};

export function EventFilters({ filters, onChange }: EventFiltersProps) {
  function update<K extends keyof AdminEventListFilters>(key: K, value: AdminEventListFilters[K]) {
    onChange({ ...filters, [key]: value, page: 1 });
  }

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    onChange({ ...filters, page: 1 });
  }

  function clear() {
    onChange({ page: 1, per_page: filters.per_page ?? 25, sort: 'starts_at', direction: 'desc' });
  }

  return (
    <Card>
      <form className="space-y-4" onSubmit={handleSubmit}>
        <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
          <Field label="Busca">
            <div className="relative">
              <Search className="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-slate-400" aria-hidden="true" />
              <input className="admin-input pl-9" value={filters.search ?? ''} onChange={(event) => update('search', event.target.value)} />
            </div>
          </Field>
          <Field label="Email responsável">
            <input className="admin-input" type="email" value={filters.owner_email ?? ''} onChange={(event) => update('owner_email', event.target.value)} />
          </Field>
          <Field label="Sistema de origem">
            <select className="admin-input" value={filters.source_system ?? ''} onChange={(event) => update('source_system', event.target.value)}>
              <option value="">Todos</option>
              <option value="calendar_global">calendar_global</option>
              <option value="home_office">home_office</option>
              <option value="microsoft_graph">microsoft_graph</option>
            </select>
          </Field>
          <Field label="Status">
            <select className="admin-input" value={filters.status ?? ''} onChange={(event) => update('status', event.target.value)}>
              <option value="">Todos</option>
              <option value="active">active</option>
              <option value="cancelled">cancelled</option>
            </select>
          </Field>
          <Field label="Publicação">
            <select className="admin-input" value={filters.publication_state ?? ''} onChange={(event) => update('publication_state', event.target.value)}>
              <option value="">Todas</option>
              <option value="linked">Vinculado</option>
              <option value="updated">Atualizado</option>
              <option value="pending">Pendente</option>
              <option value="processing">Processando</option>
              <option value="failed">Falhou</option>
              <option value="retrying">Tentando novamente</option>
              <option value="deleted">Excluído</option>
              <option value="not_applicable">Não aplicável</option>
            </select>
          </Field>
          <Field label="Operação">
            <select className="admin-input" value={filters.operation_state ?? ''} onChange={(event) => update('operation_state', event.target.value)}>
              <option value="">Todas</option>
              <option value="pending">Pendente</option>
              <option value="processing">Processando</option>
              <option value="failed">Falhou</option>
              <option value="retrying">Tentando novamente</option>
            </select>
          </Field>
          <Field label="Código da equipe">
            <input className="admin-input" value={filters.team_code ?? ''} onChange={(event) => update('team_code', event.target.value)} />
          </Field>
          <Field label="Código do setor">
            <input className="admin-input" value={filters.sector_code ?? ''} onChange={(event) => update('sector_code', event.target.value)} />
          </Field>
          <Field label="Inicia de">
            <input className="admin-input" type="datetime-local" value={filters.starts_at_from ?? ''} onChange={(event) => update('starts_at_from', event.target.value)} />
          </Field>
          <Field label="Inicia até">
            <input className="admin-input" type="datetime-local" value={filters.starts_at_to ?? ''} onChange={(event) => update('starts_at_to', event.target.value)} />
          </Field>
          <Field label="Ordenar por">
            <select className="admin-input" value={filters.sort ?? 'starts_at'} onChange={(event) => update('sort', event.target.value as AdminEventListFilters['sort'])}>
              <option value="starts_at">Início</option>
              <option value="updated_at">Atualização</option>
              <option value="created_at">Criação</option>
              <option value="owner_email">Email responsável</option>
              <option value="title">Título</option>
            </select>
          </Field>
          <Field label="Direção">
            <select className="admin-input" value={filters.direction ?? 'desc'} onChange={(event) => update('direction', event.target.value as AdminEventListFilters['direction'])}>
              <option value="desc">Decrescente</option>
              <option value="asc">Crescente</option>
            </select>
          </Field>
        </div>

        <div className="flex flex-wrap items-center justify-between gap-3">
          <label className="flex items-center gap-2 text-sm text-ink">
            <input
              type="checkbox"
              checked={filters.include_deleted === true}
              onChange={(event) => update('include_deleted', event.target.checked)}
            />
            Incluir excluídos
          </label>
          <div className="flex gap-2">
            <Button type="button" variant="secondary" onClick={clear}>
              Limpar
            </Button>
            <Button type="submit">Aplicar</Button>
          </div>
        </div>
      </form>
    </Card>
  );
}

function Field({ label, children }: { label: string; children: ReactNode }) {
  return (
    <label className="block">
      <span className="mb-1 block text-xs font-medium text-slate-600">{label}</span>
      {children}
    </label>
  );
}
