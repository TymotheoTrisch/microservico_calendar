import type { ReactNode } from 'react';
import { X } from 'lucide-react';
import { Button } from './ui/Button';

type DialogProps = {
  title: string;
  description?: ReactNode;
  onClose: () => void;
  children: ReactNode;
  footer?: ReactNode;
  size?: 'default' | 'wide';
};

export function Dialog({ title, description, onClose, children, footer, size = 'default' }: DialogProps) {
  return (
    <div className="fixed inset-0 z-50 bg-black/40 p-3 sm:p-4">
      <div className="flex min-h-full items-center justify-center">
        <section
          role="dialog"
          aria-modal="true"
          aria-labelledby="dialog-title"
          className={`flex max-h-[calc(100vh-1.5rem)] w-full flex-col overflow-hidden rounded-md border border-border bg-surface shadow-panel sm:max-h-[calc(100vh-2rem)] ${size === 'wide' ? 'max-w-5xl' : 'max-w-2xl'}`}
        >
          <header className="flex items-start justify-between gap-4 border-b border-border px-4 py-4 sm:px-5">
            <div className="min-w-0">
              <h2 id="dialog-title" className="text-base font-semibold text-ink">
                {title}
              </h2>
              {description ? <div className="mt-1 text-sm text-slate-600">{description}</div> : null}
            </div>
            <Button type="button" variant="secondary" className="h-9 w-9 shrink-0 border-slate-300 bg-white px-0 text-slate-700" onClick={onClose} aria-label="Fechar">
              <X className="h-5 w-5 stroke-[2.5]" aria-hidden="true" />
            </Button>
          </header>

          <div className="min-h-0 flex-1 overflow-y-auto px-4 py-4 sm:px-5">{children}</div>

          {footer ? <footer className="flex flex-wrap justify-end gap-2 border-t border-border px-4 py-4 sm:px-5">{footer}</footer> : null}
        </section>
      </div>
    </div>
  );
}
