import type { AdminCalendarAccessProfile } from '../../types/admin';
import type { CalendarProfileFormInput, SecurityRoleFilters } from './securityRoleTypes';

export const emptySecurityRoleFilters: SecurityRoleFilters = { status: 'enabled', scope: '' };

export const emptySecurityRoleProfile: AdminCalendarAccessProfile = {
  code: '',
  name: '',
  description: '',
  enabled: true,
  accounts_count: 0,
  can_read_own: true,
  can_write_own: false,
  can_read_team: false,
  can_write_team: false,
  can_read_sector: false,
  can_write_sector: false,
  can_read_all: false,
  can_write_all: false,
};

export function profileToInput(profile: AdminCalendarAccessProfile): CalendarProfileFormInput {
  return {
    code: profile.code,
    name: profile.name,
    description: profile.description ?? null,
    enabled: profile.enabled !== false,
    can_read_own: Boolean(profile.can_read_own),
    can_write_own: Boolean(profile.can_write_own),
    can_read_team: Boolean(profile.can_read_team),
    can_write_team: Boolean(profile.can_write_team),
    can_read_sector: Boolean(profile.can_read_sector),
    can_write_sector: Boolean(profile.can_write_sector),
    can_read_all: Boolean(profile.can_read_all),
    can_write_all: Boolean(profile.can_write_all),
  };
}

export function scopeSummary(item: AdminCalendarAccessProfile): string {
  const scopes = [];

  if (item.can_read_own || item.can_write_own) scopes.push(scopeLabel('Propria', item.can_read_own, item.can_write_own));
  if (item.can_read_team || item.can_write_team) scopes.push(scopeLabel('Equipe', item.can_read_team, item.can_write_team));
  if (item.can_read_sector || item.can_write_sector) scopes.push(scopeLabel('Setor', item.can_read_sector, item.can_write_sector));
  if (item.can_read_all || item.can_write_all) scopes.push(scopeLabel('Global', item.can_read_all, item.can_write_all));

  return scopes.length > 0 ? scopes.join(' | ') : 'Sem escopo';
}

export function profileSearchText(item: AdminCalendarAccessProfile): string {
  return [
    item.name,
    item.code,
    item.description,
    scopeSummary(item),
    item.enabled === false ? 'desativado inativo disabled' : 'ativo habilitado enabled',
    `${item.accounts_count ?? 0} contas`,
  ].filter(Boolean).join(' ');
}

export function profileHasScope(item: AdminCalendarAccessProfile, scope: string): boolean {
  if (scope === 'own') return Boolean(item.can_read_own || item.can_write_own);
  if (scope === 'team') return Boolean(item.can_read_team || item.can_write_team);
  if (scope === 'sector') return Boolean(item.can_read_sector || item.can_write_sector);
  if (scope === 'global') return Boolean(item.can_read_all || item.can_write_all);
  if (scope === 'read') return Boolean(item.can_read_own || item.can_read_team || item.can_read_sector || item.can_read_all);
  if (scope === 'write') return Boolean(item.can_write_own || item.can_write_team || item.can_write_sector || item.can_write_all);
  return true;
}

export function profileActiveFiltersCount(filters: SecurityRoleFilters): number {
  return Object.entries(filters).filter(([key, value]) => {
    if (key === 'status' && value === 'enabled') return false;
    return value !== '';
  }).length;
}

function scopeLabel(label: string, canRead?: boolean, canWrite?: boolean): string {
  if (canRead && canWrite) return `${label}: leitura e escrita`;
  if (canWrite) return `${label}: escrita`;
  return `${label}: leitura`;
}
