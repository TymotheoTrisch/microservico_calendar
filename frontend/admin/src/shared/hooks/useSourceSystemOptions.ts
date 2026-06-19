import { useMemo } from 'react';
import { useQuery } from '@tanstack/react-query';
import { adminApi } from '../../api/adminApi';

export type SourceSystemOption = {
  value: string;
  label: string;
};

const fixedSourceOptions: SourceSystemOption[] = [
  { value: 'microsoft_graph', label: 'Microsoft Graph' },
];

const knownSourceLabels: Record<string, string> = {
  admin_panel: 'Painel administrativo',
  calendar_global: 'Calendar Global',
  home_office: 'Home Office',
  microsoft_graph: 'Microsoft Graph',
};

export function useSourceSystemOptions(): SourceSystemOption[] {
  const query = useQuery({
    queryKey: ['admin-consumers', 'source-system-options'],
    queryFn: () => adminApi.consumers({ page: 1, per_page: 100 }),
    staleTime: 5 * 60 * 1000,
  });

  return useMemo(() => {
    const byValue = new Map<string, SourceSystemOption>();

    for (const consumer of query.data?.items ?? []) {
      const value = text(consumer.source_system);
      if (!value) {
        continue;
      }

      byValue.set(value, {
        value,
        label: text(consumer.display_name) || knownSourceLabels[value] || humanizeSource(value),
      });
    }

    for (const option of fixedSourceOptions) {
      byValue.set(option.value, option);
    }

    return Array.from(byValue.values()).sort((left, right) => left.label.localeCompare(right.label, 'pt-BR', { numeric: true }));
  }, [query.data?.items]);
}

export function sourceSystemLabel(value: unknown, options: SourceSystemOption[] = []): string {
  const raw = text(value);
  if (!raw) {
    return '-';
  }

  return options.find((option) => option.value === raw)?.label ?? knownSourceLabels[raw] ?? humanizeSource(raw);
}

export function sourceSystemSelectOptions(options: SourceSystemOption[], selected?: string): SourceSystemOption[] {
  if (!selected || options.some((option) => option.value === selected)) {
    return options;
  }

  return [...options, { value: selected, label: sourceSystemLabel(selected) }];
}

function humanizeSource(value: string): string {
  return value.replace(/_/g, ' ');
}

function text(value: unknown): string {
  return typeof value === 'string' ? value : '';
}
