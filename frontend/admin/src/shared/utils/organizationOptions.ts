export type OrganizationSelectOption = {
  code: string;
  name: string;
  count: number;
};

export function organizationSelectOptions(
  items: unknown,
  codeKey: string,
  nameKey: string,
): OrganizationSelectOption[] {
  if (!Array.isArray(items)) {
    return [];
  }

  const options = new Map<string, OrganizationSelectOption>();

  items.forEach((item) => {
    if (!item || typeof item !== 'object') {
      return;
    }

    const record = item as Record<string, unknown>;
    const code = typeof record[codeKey] === 'string' ? record[codeKey].trim() : '';

    if (code === '') {
      return;
    }

    const name = typeof record[nameKey] === 'string' && record[nameKey].trim() !== ''
      ? record[nameKey].trim()
      : code;
    const count = typeof record.accounts_count === 'number' ? record.accounts_count : 0;

    options.set(code, { code, name, count });
  });

  return Array.from(options.values()).sort((left, right) => left.name.localeCompare(right.name, 'pt-BR', { numeric: true }));
}
