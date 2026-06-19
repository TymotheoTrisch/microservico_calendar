import type { ReactNode } from 'react';
import { Dialog } from './Dialog';
import { Button } from './ui/Button';

type DataListFilterDialogProps = {
  title?: string;
  children: ReactNode;
  onClose: () => void;
  onClear: () => void;
};

export function DataListFilterDialog({ title = 'Filtros', children, onClose, onClear }: DataListFilterDialogProps) {
  return (
    <Dialog
      title={title}
      onClose={onClose}
      footer={
        <>
          <Button type="button" variant="secondary" onClick={onClear}>
            Limpar filtros
          </Button>
          <Button type="button" onClick={onClose}>
            Aplicar
          </Button>
        </>
      }
    >
      <div className="grid gap-3 sm:grid-cols-2">{children}</div>
    </Dialog>
  );
}
