import { Button } from './ui/Button';
import { Card } from './ui/Card';

type ConfirmDialogProps = {
  title: string;
  description: string;
  confirmLabel: string;
  onConfirm: () => void;
  disabled?: boolean;
};

export function ConfirmDialog({ title, description, confirmLabel, onConfirm, disabled = false }: ConfirmDialogProps) {
  return (
    <Card className="space-y-3">
      <div>
        <h2 className="text-sm font-semibold text-ink">{title}</h2>
        <p className="mt-1 text-sm text-slate-600">{description}</p>
      </div>
      <Button type="button" onClick={onConfirm} disabled={disabled}>
        {confirmLabel}
      </Button>
    </Card>
  );
}
