import type { FormEvent } from 'react';
import { calendarAccessProfile } from '../calendarAccounts/accountAccess';
import { Dialog } from '../../shared/components/Dialog';
import { Button } from '../../shared/components/ui/Button';
import { formatCalendarAccountDate } from './calendarAccountFormatters';
import type { CalendarAccessProfileOption, CalendarAccountItem } from './calendarAccountTypes';

type CalendarAccountAccessDialogProps = {
  account: CalendarAccountItem | undefined;
  accountId: string;
  calendarProfiles: CalendarAccessProfileOption[];
  isSaving: boolean;
  onClose: () => void;
  onSubmit: (event: FormEvent<HTMLFormElement>) => void;
};

export function CalendarAccountAccessDialog({
  account,
  accountId,
  calendarProfiles,
  isSaving,
  onClose,
  onSubmit,
}: CalendarAccountAccessDialogProps) {
  return (
    <Dialog
      title="Editar login e perfil da Conta Outlook"
      description={(
        <>
          Conta {String(account?.owner_email ?? '-')} <span className="break-all font-mono text-xs">({accountId})</span>
        </>
      )}
      onClose={onClose}
      footer={(
        <>
          <Button type="button" variant="secondary" onClick={onClose}>Cancelar</Button>
          <Button type="submit" form="calendar-access-form" disabled={isSaving}>Salvar acesso</Button>
        </>
      )}
    >
      <form id="calendar-access-form" className="space-y-3" onSubmit={onSubmit}>
        <label className="flex items-center gap-2 text-sm font-semibold text-ink">
          <input name="sync_enabled" type="checkbox" defaultChecked={account?.sync_enabled === true} />
          Conta ativa para sincronização operacional
        </label>
        <label className="flex items-center gap-2 text-sm font-semibold text-ink">
          <input name="panel_access_enabled" type="checkbox" defaultChecked={account?.panel_access_enabled === true} />
          Permitir login no painel para esta Conta Outlook
        </label>
        <label className="block text-sm font-semibold text-ink">
          Perfil de calendário
          <select name="calendar_access_profile" required className="mt-1 h-10 w-full rounded-md border border-border px-3 text-sm" defaultValue={String(calendarAccessProfile(account ?? {}).code ?? '')}>
            <option value="" disabled>Selecione um perfil</option>
            {calendarProfiles.map((item) => <option key={item.code} value={item.code}>{item.name}</option>)}
          </select>
        </label>
        <label className="block text-sm font-semibold text-ink">
          Notas de acesso
          <textarea name="panel_access_notes" className="mt-1 min-h-24 w-full rounded-md border border-border px-3 py-2 text-sm" defaultValue={String(account?.panel_access_notes ?? '')} />
        </label>
        <p className="text-sm text-slate-600">
          O login no painel é controlado somente pela opção "Permitir login". O status interno é atualizado automaticamente para ativo ou desativado conforme essa opção.
        </p>
        <p className="text-sm text-slate-600">
          "Conta ativa para sincronização operacional" controla apenas se a conta participa das rotinas de sync e emissão operacional; não concede login administrativo.
        </p>
        <dl className="grid gap-2 rounded-md border border-border bg-slate-50 p-3 text-xs text-slate-600 sm:grid-cols-2">
          <div>
            <dt className="font-semibold text-ink">Perfil atual</dt>
            <dd>{calendarAccessProfile(account ?? {}).name}</dd>
          </div>
          <div>
            <dt className="font-semibold text-ink">Última alteração</dt>
            <dd>{formatCalendarAccountDate(account?.updated_at)}</dd>
          </div>
          <div>
            <dt className="font-semibold text-ink">Objeto Entra</dt>
            <dd className="break-all">{String(account?.entra_object_id ?? '-')}</dd>
          </div>
          <div>
            <dt className="font-semibold text-ink">Tenant Entra</dt>
            <dd className="break-all">{String(account?.entra_tenant_id ?? '-')}</dd>
          </div>
        </dl>
        <p className="text-xs text-slate-500">Ao salvar, apenas esta linha de calendar_accounts é atualizada; perfis são referências compartilhadas.</p>
      </form>
    </Dialog>
  );
}
