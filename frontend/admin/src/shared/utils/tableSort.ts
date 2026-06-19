export function sortTableItems<T>(
  items: T[],
  value: (item: T) => string | number | null | undefined,
  direction: 'asc' | 'desc',
): T[] {
  return [...items].sort((left, right) => {
    const comparison = String(value(left) ?? '').localeCompare(String(value(right) ?? ''), 'pt-BR', { numeric: true });
    return direction === 'asc' ? comparison : -comparison;
  });
}
