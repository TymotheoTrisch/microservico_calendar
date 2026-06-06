type OperationalDateTimeVariant = 'short' | 'full';

const configuredTimeZone = import.meta.env.VITE_ADMIN_DISPLAY_TIMEZONE;

export const adminDisplayTimeZone =
  typeof configuredTimeZone === 'string' && configuredTimeZone.trim() !== ''
    ? configuredTimeZone.trim()
    : 'America/Sao_Paulo';

export function formatOperationalDateTime(
  value: unknown,
  options: { variant?: OperationalDateTimeVariant; timeZone?: string } = {},
): string {
  if (value == null || value === '') {
    return '-';
  }

  const date = new Date(String(value));

  if (Number.isNaN(date.getTime())) {
    return 'Data inválida';
  }

  const variant = options.variant ?? 'short';

  return new Intl.DateTimeFormat('pt-BR', {
    dateStyle: variant === 'full' ? 'medium' : 'short',
    timeStyle: variant === 'full' ? 'medium' : 'short',
    timeZone: options.timeZone ?? adminDisplayTimeZone,
  }).format(date);
}

export function formatCalendarDateTime(value: string | null | undefined): string {
  if (!value) {
    return 'sem data';
  }

  const date = new Date(value);

  if (Number.isNaN(date.getTime())) {
    return 'Data inválida';
  }

  return new Intl.DateTimeFormat('pt-BR', {
    dateStyle: 'short',
    timeStyle: 'short',
  }).format(date);
}
