import { useEffect, useLayoutEffect, useRef, useState, type ReactNode } from 'react';
import { EllipsisVertical, type LucideIcon } from 'lucide-react';
import { createPortal } from 'react-dom';
import { Button } from './ui/Button';

export function ActionMenu({ children, label = 'Abrir ações' }: { children: ReactNode; label?: string }) {
  const [open, setOpen] = useState(false);
  const [position, setPosition] = useState({ right: 8, top: 0 });
  const container = useRef<HTMLDivElement>(null);
  const button = useRef<HTMLButtonElement>(null);

  useEffect(() => {
    function close(event: MouseEvent) {
      if (!container.current?.contains(event.target as Node)) setOpen(false);
    }
    document.addEventListener('mousedown', close);
    return () => document.removeEventListener('mousedown', close);
  }, []);

  useLayoutEffect(() => {
    if (!open) {
      return undefined;
    }

    function updatePosition() {
      const rect = button.current?.getBoundingClientRect();

      if (!rect) {
        return;
      }

      setPosition({
        right: Math.max(8, window.innerWidth - rect.right),
        top: rect.bottom + 4,
      });
    }

    updatePosition();
    window.addEventListener('scroll', updatePosition, true);
    window.addEventListener('resize', updatePosition);

    return () => {
      window.removeEventListener('scroll', updatePosition, true);
      window.removeEventListener('resize', updatePosition);
    };
  }, [open]);

  return (
    <div ref={container} className="relative inline-flex">
      <Button ref={button} type="button" variant="secondary" className="h-8 w-8 px-0 text-slate-700" aria-label={label} onClick={() => setOpen((value) => !value)}>
        <EllipsisVertical className="h-4 w-4 stroke-[2.5]" aria-hidden="true" />
      </Button>
      {open && button.current ? createPortal(
        <div
          className="fixed z-[70] min-w-52 space-y-1 rounded-md border border-border bg-white p-1.5 shadow-panel"
          style={position}
          onMouseDown={(event) => event.stopPropagation()}
          onClick={() => setOpen(false)}
        >
          {children}
        </div>,
        document.body,
      ) : null}
    </div>
  );
}

export function ActionMenuItem({
  children,
  danger = false,
  description,
  disabled = false,
  icon: Icon,
  onClick,
}: {
  children: ReactNode;
  danger?: boolean;
  description?: string;
  disabled?: boolean;
  icon?: LucideIcon;
  onClick: () => void;
}) {
  return (
    <button
      type="button"
      disabled={disabled}
      className={`flex w-full gap-2 rounded px-3 py-2 text-left text-sm disabled:cursor-not-allowed disabled:opacity-40 ${danger ? 'text-danger hover:bg-red-50' : 'text-ink hover:bg-muted'}`}
      onClick={onClick}
    >
      {Icon ? <Icon className="mt-0.5 h-4 w-4 shrink-0 stroke-[2.25]" aria-hidden="true" /> : null}
      <span className="min-w-0">
        <span className="block font-medium">{children}</span>
        {description ? <span className={`mt-0.5 block text-xs ${danger ? 'text-red-700' : 'text-slate-500'}`}>{description}</span> : null}
      </span>
    </button>
  );
}
