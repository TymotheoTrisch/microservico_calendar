import { type FormEvent } from 'react';
import { DataTable } from '../../shared/components/DataTable';
import { Dialog } from '../../shared/components/Dialog';
import { ErrorState } from '../../shared/components/States';
import { Button } from '../../shared/components/ui/Button';
import type { AdminCalendarAccessProfile } from '../../types/admin';
import type { CalendarProfileFormInput, SecurityRoleDialogState } from './securityRoleTypes';

type SecurityRoleDialogProps = {
  mode: SecurityRoleDialogState['mode'];
  profile: AdminCalendarAccessProfile;
  isSaving: boolean;
  error: string | null;
  onClose: () => void;
  onSubmit: (input: CalendarProfileFormInput) => void;
};

const scopeRows: Array<{ label: string; read: keyof CalendarProfileFormInput; write: keyof CalendarProfileFormInput }> = [
  { label: 'Propria conta', read: 'can_read_own', write: 'can_write_own' },
  { label: 'Equipe', read: 'can_read_team', write: 'can_write_team' },
  { label: 'Setor', read: 'can_read_sector', write: 'can_write_sector' },
  { label: 'Todos os calendarios', read: 'can_read_all', write: 'can_write_all' },
];

export function SecurityRoleDialog({ mode, profile, isSaving, error, onClose, onSubmit }: SecurityRoleDialogProps) {
  const canDisable = Number(profile.accounts_count ?? 0) === 0;

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();

    const form = new FormData(event.currentTarget);
    const input: CalendarProfileFormInput = {
      code: String(form.get('code') ?? '').trim(),
      name: String(form.get('name') ?? '').trim(),
      description: String(form.get('description') ?? '').trim() || null,
      enabled: form.has('enabled'),
      can_read_own: form.has('can_read_own'),
      can_write_own: form.has('can_write_own'),
      can_read_team: form.has('can_read_team'),
      can_write_team: form.has('can_write_team'),
      can_read_sector: form.has('can_read_sector'),
      can_write_sector: form.has('can_write_sector'),
      can_read_all: form.has('can_read_all'),
      can_write_all: form.has('can_write_all'),
    };

    if (!canDisable && profile.enabled !== false) {
      input.enabled = true;
    }

    onSubmit(input);
  }

  return (
    <Dialog
      title={mode === 'create' ? 'Novo perfil de calendario' : 'Editar perfil de calendario'}
      description={mode === 'edit' ? `${profile.name} (${profile.code})` : 'Crie um perfil funcional para atribuir a Contas Outlook.'}
      size="wide"
      onClose={onClose}
      footer={
        <>
          <Button type="button" variant="secondary" onClick={onClose} disabled={isSaving}>
            Cancelar
          </Button>
          <Button type="submit" form="calendar-profile-form" disabled={isSaving}>
            {isSaving ? 'Salvando...' : mode === 'create' ? 'Criar perfil' : 'Salvar'}
          </Button>
        </>
      }
    >
      <form id="calendar-profile-form" className="space-y-4" onSubmit={handleSubmit}>
        {error ? <ErrorState message={error} /> : null}

        <div className="grid gap-3 md:grid-cols-2">
          <label className="block text-sm font-semibold text-ink">
            Codigo tecnico
            <input
              name="code"
              required
              maxLength={120}
              pattern="[a-z0-9_]+"
              defaultValue={profile.code}
              className="mt-1 h-10 w-full rounded-md border border-border px-3 font-mono text-sm"
              placeholder="exemplo_equipe_leitura"
            />
          </label>
          <label className="block text-sm font-semibold text-ink">
            Nome
            <input name="name" required maxLength={120} defaultValue={profile.name} className="mt-1 h-10 w-full rounded-md border border-border px-3 text-sm" />
          </label>
        </div>

        <label className="block text-sm font-semibold text-ink">
          Descricao
          <textarea
            name="description"
            maxLength={500}
            defaultValue={profile.description ?? ''}
            className="mt-1 min-h-20 w-full rounded-md border border-border px-3 py-2 text-sm"
          />
        </label>

        <label className="flex items-center gap-2 text-sm font-semibold text-ink">
          <input
            name="enabled"
            type="checkbox"
            defaultChecked={profile.enabled !== false}
            disabled={!canDisable && profile.enabled !== false}
            className="h-4 w-4 rounded border-border"
          />
          Perfil ativo
        </label>
        {!canDisable && profile.enabled !== false ? (
          <p className="text-sm text-slate-600">Este perfil esta em uso por {profile.accounts_count} contas e nao pode ser desativado ate ser removido delas.</p>
        ) : null}

        <DataTable
          items={scopeRows}
          rowKey={(row) => row.label}
          emptyMessage="Nenhum escopo disponivel."
          columns={[
            { key: 'scope', header: 'Escopo', sortValue: (row) => row.label, render: (row) => <span className="font-medium text-ink">{row.label}</span> },
            {
              key: 'read',
              header: 'Leitura',
              render: (row) => <input name={row.read} type="checkbox" defaultChecked={Boolean(profile[row.read])} className="h-4 w-4 rounded border-border" />,
            },
            {
              key: 'write',
              header: 'Escrita / operacao',
              render: (row) => <input name={row.write} type="checkbox" defaultChecked={Boolean(profile[row.write])} className="h-4 w-4 rounded border-border" />,
            },
          ]}
        />
      </form>
    </Dialog>
  );
}
