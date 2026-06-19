import { Dialog } from '../../shared/components/Dialog';
import { Button } from '../../shared/components/ui/Button';
import type { CalendarAccountItem, CalendarAccountRangeInput } from './calendarAccountTypes';

type CalendarAccountRangeDialogProps = {
  account: CalendarAccountItem | undefined;
  accountId: string;
  input: CalendarAccountRangeInput;
  isPending: boolean;
  onChange: (input: CalendarAccountRangeInput) => void;
  onClose: () => void;
  onSubmit: () => void;
};

export function CalendarAccountRangeDialog({
  account,
  accountId,
  input,
  isPending,
  onChange,
  onClose,
  onSubmit,
}: CalendarAccountRangeDialogProps) {
  return (
    <Dialog
      title="Sincronizar intervalo"
      description={(
        <>
          Conta {String(account?.owner_email ?? '-')} <span className="break-all font-mono text-xs">({accountId})</span>
        </>
      )}
      onClose={onClose}
      footer={(
        <>
          <Button type="button" variant="secondary" onClick={onClose}>Cancelar</Button>
          <Button type="button" disabled={isPending || !input.starts_at || !input.ends_at} onClick={onSubmit}>
            Executar intervalo
          </Button>
        </>
      )}
    >
      <div className="grid gap-3 sm:grid-cols-2">
        <label className="text-sm font-semibold text-ink">
          Início
          <input
            className="mt-1 h-10 w-full rounded-md border border-border px-3 text-sm"
            type="datetime-local"
            value={input.starts_at}
            onChange={(event) => onChange({ ...input, starts_at: event.target.value })}
          />
        </label>
        <label className="text-sm font-semibold text-ink">
          Fim
          <input
            className="mt-1 h-10 w-full rounded-md border border-border px-3 text-sm"
            type="datetime-local"
            value={input.ends_at}
            onChange={(event) => onChange({ ...input, ends_at: event.target.value })}
          />
        </label>
      </div>
      <p className="mt-3 text-sm text-slate-600">A ação cria um job de sync range apenas para a conta selecionada e atualiza a lista após o aceite da Admin API.</p>
    </Dialog>
  );
}
