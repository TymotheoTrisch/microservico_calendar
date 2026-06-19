import type { FormEvent } from 'react';
import { Dialog } from '../../shared/components/Dialog';
import { Button } from '../../shared/components/ui/Button';
import type { CalendarAccessProfileOption, CreateCalendarAccountInput } from './calendarAccountTypes';

type CreateCalendarAccountDialogProps = {
  isLoadingProfiles: boolean;
  isSaving: boolean;
  onClose: () => void;
  onSubmit: (input: CreateCalendarAccountInput) => void;
  profiles: CalendarAccessProfileOption[];
};

export function CreateCalendarAccountDialog({
  isLoadingProfiles,
  isSaving,
  onClose,
  onSubmit,
  profiles,
}: CreateCalendarAccountDialogProps) {
  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();

    const form = new FormData(event.currentTarget);
    onSubmit({
      owner_email: String(form.get('owner_email') ?? '').trim().toLowerCase(),
      sync_enabled: form.get('sync_enabled') === 'on',
      panel_access_enabled: form.get('panel_access_enabled') === 'on',
      calendar_access_profile: String(form.get('calendar_access_profile') ?? '').trim(),
      panel_access_notes: String(form.get('panel_access_notes') ?? '').trim() || null,
    });
  }

  return (
    <Dialog
      title="Cadastrar Conta Outlook"
      description="Crie o cadastro local e solicite a sincronização completa inicial pela Admin API."
      size="wide"
      onClose={onClose}
      footer={(
        <>
          <Button type="button" variant="secondary" onClick={onClose} disabled={isSaving}>Cancelar</Button>
          <Button type="submit" form="calendar-account-create-form" disabled={isSaving || profiles.length === 0}>
            {isSaving ? 'Cadastrando...' : 'Cadastrar e sincronizar'}
          </Button>
        </>
      )}
    >
      <form id="calendar-account-create-form" className="space-y-4" onSubmit={handleSubmit}>
        <div className="grid gap-3 md:grid-cols-2">
          <label className="block text-sm font-semibold text-ink">
            Email da Conta Outlook
            <input name="owner_email" required type="email" maxLength={190} className="admin-input mt-1" placeholder="usuario@empresa.com.br" />
          </label>
          <div className="rounded-md border border-border bg-slate-50 px-3 py-2 text-sm text-slate-600">
            <p className="font-semibold text-ink">Escopo</p>
            <p className="mt-1">Conta geral da plataforma, disponível para as integrações autorizadas.</p>
          </div>
        </div>

        <div className="grid gap-3 md:grid-cols-2">
          <label className="flex items-center gap-2 rounded-md border border-border bg-slate-50 px-3 py-2 text-sm font-semibold text-ink">
            <input name="sync_enabled" type="checkbox" defaultChecked />
            Conta ativa para sincronização operacional
          </label>
          <label className="flex items-center gap-2 rounded-md border border-border bg-slate-50 px-3 py-2 text-sm font-semibold text-ink">
            <input name="panel_access_enabled" type="checkbox" />
            Permitir login no painel para esta conta
          </label>
        </div>

        <label className="block text-sm font-semibold text-ink">
          Perfil de calendário
          <select name="calendar_access_profile" required className="admin-input mt-1" disabled={isLoadingProfiles}>
            <option value="">{isLoadingProfiles ? 'Carregando perfis...' : 'Selecione um perfil'}</option>
            {profiles.map((item) => <option key={item.code} value={item.code}>{item.name}</option>)}
          </select>
        </label>

        <label className="block text-sm font-semibold text-ink">
          Notas de acesso
          <textarea name="panel_access_notes" maxLength={2000} className="mt-1 min-h-24 w-full rounded-md border border-border px-3 py-2 text-sm" />
        </label>

        <p className="text-sm text-slate-600">
          O cadastro cria a Conta Outlook local e agenda um job de sincronização completa. Acompanhe a execução em Jobs ou Status de sincronização.
        </p>
      </form>
    </Dialog>
  );
}
