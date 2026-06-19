import type { Dispatch, SetStateAction } from 'react';
import type { AdminConsumer, AdminConsumerGrant, AdminListFilters } from '../../types/admin';
import { grantTypeOptions, knownSourceOptions } from './consumerConstants';

export function updateConsumerFilters(setFilters: Dispatch<SetStateAction<AdminListFilters>>, patch: Partial<AdminListFilters>) {
  setFilters((current) => ({ ...current, ...patch, page: 1 }));
}

export function activeConsumerFilterCount(filters: AdminListFilters, ignored: string[]): number {
  return Object.entries(filters).filter(([key, value]) => !ignored.includes(key) && value !== undefined && value !== null && value !== '').length;
}

export function asAccessMode(value: string): AdminListFilters['access_mode'] {
  return value === 'all_accounts' || value === 'grants' ? value : undefined;
}

export function accessLabel(consumer: AdminConsumer): string {
  return consumer.allow_all_accounts ? 'Todas as contas' : 'Limitado por grants';
}

export function formatSource(value: string): string {
  return Object.fromEntries(knownSourceOptions)[value] ?? value.replace(/_/g, ' ');
}

export function formatDate(value: string | null | undefined): string {
  if (!value) return '-';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return value;

  return new Intl.DateTimeFormat('pt-BR', {
    dateStyle: 'short',
    timeStyle: 'short',
  }).format(date);
}

export function formatGrant(grant: AdminConsumerGrant): string {
  return `${grantTypeLabel(grant.grant_type)}: ${grant.grant_value}`;
}

export function grantTypeLabel(value: string): string {
  return Object.fromEntries(grantTypeOptions)[value] ?? value.replace(/_/g, ' ');
}

export function grantPlaceholder(type: string): string {
  if (type === 'owner_email') return 'usuario@empresa.com';
  if (type === 'team_code') return 'Código da equipe';
  if (type === 'sector_code') return 'Código do setor';
  if (type === 'event_source') return 'Ex.: external_partner';
  return 'Valor do grant';
}
