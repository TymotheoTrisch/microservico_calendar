export type AccountAccess = {
  calendar_account_id?: string;
  owner_email?: string;
  can_read?: boolean;
  can_write?: boolean;
  read_sources?: string[];
  write_sources?: string[];
};

export type CurrentOperatorAccess = {
  can_read: boolean;
  can_operate: boolean;
  reason: string;
  source: string;
};

export function calendarAccessProfile(item: Record<string, unknown>): { code: string | null; name: string } {
  const profile = item.calendar_access_profile as { code?: string | null; name?: string } | undefined;

  return {
    code: profile?.code ?? null,
    name: profile?.name ?? 'Sem perfil de calendário',
  };
}

export function currentOperatorAccess(item: Record<string, unknown>): CurrentOperatorAccess {
  const direct = item.current_operator_access as { can_read?: boolean; can_operate?: boolean; reason?: string; source?: string } | undefined;

  if (direct) {
    return {
      can_read: direct.can_read === true,
      can_operate: direct.can_operate === true,
      reason: direct.reason ?? 'Sem explicacao de governanca.',
      source: direct.source ?? 'none',
    };
  }

  const governance = item.admin_governance as { current_operator_access?: { can_read?: boolean; can_operate?: boolean; reason?: string; source?: string }; current_admin?: { can_read?: boolean; can_write?: boolean; reason?: string } } | undefined;
  const operator = governance?.current_operator_access;

  if (operator) {
    return {
      can_read: operator.can_read === true,
      can_operate: operator.can_operate === true,
      reason: operator.reason ?? 'Sem explicacao de governanca.',
      source: operator.source ?? 'none',
    };
  }

  const current = governance?.current_admin ?? {};

  return {
    can_read: current.can_read === true,
    can_operate: current.can_write === true,
    reason: current.reason ?? 'Sem explicacao de governanca.',
    source: 'legacy',
  };
}

export function operatorAccessReason(access: CurrentOperatorAccess): string {
  if (access.source === 'platform_admin') {
    return 'Você tem acesso global porque está logado como platform_admin.';
  }

  return access.reason;
}

export function governanceEntries(item: Record<string, unknown>, key: 'readers' | 'writers'): AccountAccess[] {
  const governance = item.admin_governance as { readers?: AccountAccess[]; writers?: AccountAccess[] } | undefined;

  return governance?.[key] ?? [];
}

export function sourceLabels(sources?: string[]): string {
  const labels: Record<string, string> = {
    own: 'própria conta',
    team: 'equipe',
    sector: 'setor',
    global: 'global',
    global_calendar_profile: 'perfil global de calendário',
    platform_admin: 'platform_admin',
  };

  const mapped = (sources ?? []).map((source) => labels[source] ?? source);

  return mapped.length > 0 ? mapped.join(', ') : '-';
}

export function isCalendarProfileCode(code: string): boolean {
  return !['platform_admin', 'security_admin', 'sync_operator', 'operations_viewer', 'platform_admin_all'].includes(code)
    && !code.startsWith('platform_');
}
