import { useMemo, useState } from 'react';
import { Plus, Trash2 } from 'lucide-react';
import { useQuery } from '@tanstack/react-query';
import { adminApi } from '../../api/adminApi';
import { Button } from '../../shared/components/ui/Button';
import { organizationSelectOptions } from '../../shared/utils/organizationOptions';
import type { AdminConsumer, AdminConsumerGrant } from '../../types/admin';
import { eventSourceOptions, grantTypeOptions } from './consumerConstants';
import { formatGrant, formatSource, grantPlaceholder, grantTypeLabel } from './consumerFormatters';

type GrantOption = {
  value: string;
  label: string;
};

export function GrantEditor({
  grants,
  onChange,
  disabled = false,
}: {
  grants: AdminConsumerGrant[];
  onChange: (next: AdminConsumerGrant[]) => void;
  disabled?: boolean;
}) {
  const [grantType, setGrantType] = useState<string>(grantTypeOptions[0][0]);
  const [grantValue, setGrantValue] = useState('');
  const normalizedSearch = grantValue.trim().toLowerCase();
  const accountOptionsQuery = useQuery({
    queryKey: ['admin-consumer-grant-options', 'owner_email', normalizedSearch],
    queryFn: () => adminApi.calendarAccounts({ search: normalizedSearch || undefined, per_page: 20 }),
    enabled: !disabled && grantType === 'owner_email',
    staleTime: 30000,
  });
  const organizationOptionsQuery = useQuery({
    queryKey: ['admin-consumer-grant-options', 'organization'],
    queryFn: () => adminApi.organization({ per_page: 250 }),
    enabled: !disabled && ['team_code', 'sector_code'].includes(grantType),
    staleTime: 60000,
  });
  const consumerOptionsQuery = useQuery({
    queryKey: ['admin-consumer-grant-options', 'event_source'],
    queryFn: () => adminApi.consumers({ per_page: 100 }),
    enabled: !disabled && grantType === 'event_source',
    staleTime: 60000,
  });
  const grantOptions = useMemo(
    () => buildGrantOptions(
      grantType,
      accountOptionsQuery.data?.items,
      organizationOptionsQuery.data,
      consumerOptionsQuery.data?.items,
      normalizedSearch,
    ),
    [
      accountOptionsQuery.data?.items,
      consumerOptionsQuery.data?.items,
      grantType,
      normalizedSearch,
      organizationOptionsQuery.data,
    ],
  );
  const isLoadingOptions = accountOptionsQuery.isFetching || organizationOptionsQuery.isFetching || consumerOptionsQuery.isFetching;
  const grantOptionsId = `consumer-grant-options-${grantType}`;

  function addGrant() {
    if (disabled) return;
    const value = grantValue.trim();
    if (!value || grants.some((grant) => grant.grant_type === grantType && grant.grant_value === value)) return;
    onChange([...grants, { grant_type: grantType, grant_value: value }].sort((a, b) => formatGrant(a).localeCompare(formatGrant(b))));
    setGrantValue('');
  }

  return (
    <div className="space-y-3">
      {disabled ? (
        <p className="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">
          Acesso global ativo: estes grants ficam guardados, mas nao restringem este consumer agora.
        </p>
      ) : null}
      <div className="grid gap-2 sm:grid-cols-[180px_minmax(0,1fr)_auto]">
        <select className="admin-input" value={grantType} disabled={disabled} onChange={(event) => setGrantType(event.target.value)}>
          {grantTypeOptions.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
        </select>
        <input
          className="admin-input"
          value={grantValue}
          disabled={disabled}
          list={grantOptionsId}
          placeholder={grantPlaceholder(grantType)}
          onChange={(event) => setGrantValue(event.target.value)}
          onKeyDown={(event) => { if (event.key === 'Enter') { event.preventDefault(); addGrant(); } }}
        />
        <datalist id={grantOptionsId}>
          {grantOptions.map((option) => <option key={`${option.value}:${option.label}`} value={option.value}>{option.label}</option>)}
        </datalist>
        <Button type="button" variant="secondary" onClick={addGrant} disabled={disabled || !grantValue.trim()}><Plus className="h-4 w-4" />Adicionar</Button>
      </div>
      {!disabled ? (
        <p className="text-xs text-slate-500">
          {isLoadingOptions ? 'Buscando opções...' : grantOptionHint(grantType, grantOptions.length)}
        </p>
      ) : null}
      {grants.length === 0 ? (
        <div className="rounded-md border border-dashed border-border px-4 py-6 text-center text-sm text-slate-500">Nenhum grant configurado.</div>
      ) : (
        <div className="divide-y divide-border overflow-hidden rounded-md border border-border">
          {grants.map((grant, index) => (
            <div key={`${grant.grant_type}:${grant.grant_value}`} className="flex items-center justify-between gap-3 bg-white px-3 py-2">
              <div className="min-w-0">
                <p className="text-xs font-medium text-slate-500">{grantTypeLabel(grant.grant_type)}</p>
                <p className="truncate font-mono text-xs text-ink" title={grant.grant_value}>{grant.grant_value}</p>
              </div>
              <Button type="button" variant="secondary" className="h-8 w-8 px-0" aria-label="Remover grant" disabled={disabled} onClick={() => onChange(grants.filter((_, current) => current !== index))}><Trash2 className="h-4 w-4" /></Button>
            </div>
          ))}
        </div>
      )}
    </div>
  );
}

export function GrantSummary({ grants, allowAll }: { grants: AdminConsumerGrant[]; allowAll: boolean }) {
  if (allowAll) return <span className="text-sm text-slate-500">Não limitam o alcance</span>;
  if (grants.length === 0) return <span className="text-sm font-medium text-red-700">Sem acesso configurado</span>;
  return (
    <div className="min-w-52 space-y-1 text-xs">
      {grants.slice(0, 3).map((grant) => <p key={`${grant.grant_type}:${grant.grant_value}`} className="truncate text-slate-600" title={formatGrant(grant)}>{grantTypeLabel(grant.grant_type)}: {grant.grant_value}</p>)}
      {grants.length > 3 ? <p className="font-medium text-slate-500">+ {grants.length - 3} grant(s)</p> : null}
    </div>
  );
}

function buildGrantOptions(
  grantType: string,
  accounts: Record<string, unknown>[] | undefined,
  organization: Record<string, unknown> | undefined,
  consumers: AdminConsumer[] | undefined,
  search: string,
): GrantOption[] {
  if (grantType === 'owner_email') {
    return (accounts ?? [])
      .map((account) => {
        const email = textValue(account.owner_email);
        const displayName = textValue(account.display_name);

        return email ? { value: email, label: displayName ? `${displayName} <${email}>` : email } : null;
      })
      .filter((option): option is GrantOption => option !== null);
  }

  if (grantType === 'team_code') {
    return organizationSelectOptions(organization?.teams, 'team_code', 'team_name')
      .filter((team) => matchesGrantSearch([team.code, team.name], search))
      .map((team) => ({ value: team.code, label: `${team.name} (${team.count} conta${team.count === 1 ? '' : 's'})` }));
  }

  if (grantType === 'sector_code') {
    return organizationSelectOptions(organization?.sectors, 'sector_code', 'sector_name')
      .filter((sector) => matchesGrantSearch([sector.code, sector.name], search))
      .map((sector) => ({ value: sector.code, label: `${sector.name} (${sector.count} conta${sector.count === 1 ? '' : 's'})` }));
  }

  if (grantType === 'event_source') {
    const values = new Set([...eventSourceOptions, ...(consumers ?? []).map((consumer) => consumer.source_system)]);

    return Array.from(values)
      .filter((value) => value && matchesGrantSearch([value, formatSource(value)], search))
      .sort((left, right) => left.localeCompare(right))
      .map((value) => ({ value, label: formatSource(value) }));
  }

  return [];
}

function matchesGrantSearch(values: string[], search: string): boolean {
  if (!search) return true;
  return values.some((value) => value.toLowerCase().includes(search));
}

function textValue(value: unknown): string {
  return typeof value === 'string' ? value.trim() : '';
}

function grantOptionHint(grantType: string, count: number): string {
  const suffix = count > 0 ? `${count} opção${count === 1 ? '' : 'ões'} encontrada${count === 1 ? '' : 's'}.` : 'Nenhuma opção encontrada; ainda é possível informar um valor válido manualmente.';

  if (grantType === 'owner_email') return `Busque pelo e-mail ou nome da conta Outlook. ${suffix}`;
  if (grantType === 'team_code') return `Selecione uma equipe classificada no snapshot organizacional. ${suffix}`;
  if (grantType === 'sector_code') return `Selecione um setor classificado no snapshot organizacional. ${suffix}`;
  if (grantType === 'event_source') return `Selecione a origem/source_system do evento. ${suffix}`;

  return suffix;
}
