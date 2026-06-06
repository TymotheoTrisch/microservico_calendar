import { FormEvent, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { hasPermission } from '../auth/permissions';
import { useAuth } from '../auth/useAuth';
import { DataTable } from '../shared/components/DataTable';
import { FilterBar } from '../shared/components/FilterBar';
import { PageHeader } from '../shared/components/PageHeader';
import { StatusBadge } from '../shared/components/StatusBadge';
import { ErrorState, LoadingState } from '../shared/components/States';
import { Button } from '../shared/components/ui/Button';
import { formatOperationalDateTime } from '../shared/formatters/dateTime';
import type { AdminListFilters } from '../types/admin';

export function CalendarAccountsPage() {
  const { user } = useAuth();
  const canManageCalendarAccess = hasPermission(user?.permissions, 'admin.calendar_access.manage');
  const [filters, setFilters] = useState<AdminListFilters>({ page: 1, per_page: 25 });
  const [rangeAccountId, setRangeAccountId] = useState<string | null>(null);
  const [accessAccountId, setAccessAccountId] = useState<string | null>(null);
  const [rangeInput, setRangeInput] = useState({ starts_at: '', ends_at: '' });
  const [feedback, setFeedback] = useState<string | null>(null);
  const queryClient = useQueryClient();
  const query = useQuery({ queryKey: ['admin-calendar-accounts', filters], queryFn: () => adminApi.calendarAccounts(filters) });
  const accessProfilesQuery = useQuery({ queryKey: ['admin-calendar-access-profiles'], queryFn: adminApi.calendarAccessProfiles, enabled: canManageCalendarAccess });
  const action = useMutation({
    mutationFn: (input: { type: 'full' | 'incremental' | 'range' | 'recover'; accountId: string; starts_at?: string; ends_at?: string }) => {
      if (input.type === 'full') return adminApi.syncAccountFull(input.accountId);
      if (input.type === 'incremental') return adminApi.syncAccountIncremental(input.accountId);
      if (input.type === 'recover') return adminApi.recoverAccount(input.accountId);
      return adminApi.syncAccountRange(input.accountId, { starts_at: input.starts_at ?? '', ends_at: input.ends_at ?? '' });
    },
    onSuccess: async (result) => {
      setFeedback(`${result.operation}: ${result.status}. ${result.sync_job_id ? `Job ${result.sync_job_id}.` : ''} ${result.next_step ?? ''}`);
      await queryClient.invalidateQueries({ queryKey: ['admin-calendar-accounts'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-sync-status'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-jobs'] });
    },
  });
  const accessMutation = useMutation({
    mutationFn: (input: {
      accountId: string;
      panel_access_enabled: boolean;
      panel_access_status: 'active' | 'disabled';
      calendar_access_profile: string | null;
      panel_access_notes: string | null;
    }) => adminApi.updateCalendarAccountPanelAccess(input.accountId, input),
    onSuccess: async (result) => {
      setFeedback(String(result.message ?? 'Apenas esta conta foi atualizada.'));
      setAccessAccountId(null);
      await queryClient.invalidateQueries({ queryKey: ['admin-calendar-accounts'] });
    },
  });
  const items = useMemo(() => query.data?.items ?? [], [query.data?.items]);
  const pagination = query.data?.pagination;
  const rangeAccount = useMemo(() => items.find((item) => String(item.id ?? '') === rangeAccountId), [items, rangeAccountId]);
  const accessAccount = useMemo(() => items.find((item) => String(item.id ?? '') === accessAccountId), [items, accessAccountId]);
  const accessProfiles = accessProfilesQuery.data ?? [];
  const calendarProfiles = useMemo(() => accessProfiles.filter((profile) => isCalendarProfileCode(profile.code)), [accessProfiles]);

  return (
    <>
      <PageHeader title="Contas de calendário" description="Governança operacional das mailboxes Outlook, snapshots locais e ações de sync por conta." />
      <div className="space-y-4">
        <FilterBar
          search={filters.search}
          onSearchChange={(search) => setFilters((current) => ({ ...current, search, page: 1 }))}
          onClear={() => setFilters({ page: 1, per_page: 25 })}
        >
          <input className="h-10 rounded-md border border-border px-3 text-sm" placeholder="owner_email" value={filters.owner_email ?? ''} onChange={(event) => setFilters((current) => ({ ...current, owner_email: event.target.value, page: 1 }))} />
          <input className="h-10 rounded-md border border-border px-3 text-sm" placeholder="team_code" value={filters.team_code ?? ''} onChange={(event) => setFilters((current) => ({ ...current, team_code: event.target.value, page: 1 }))} />
          <input className="h-10 rounded-md border border-border px-3 text-sm" placeholder="sector_code" value={filters.sector_code ?? ''} onChange={(event) => setFilters((current) => ({ ...current, sector_code: event.target.value, page: 1 }))} />
        </FilterBar>
        {query.isLoading ? <LoadingState label="Carregando contas..." /> : null}
        {query.isError ? <ErrorState message={query.error.message} /> : null}
        {action.isError ? <ErrorState message={action.error.message} /> : null}
        {accessMutation.isError ? <ErrorState message={accessMutation.error.message} /> : null}
        {feedback ? <div className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700">{feedback}</div> : null}
        {query.data ? (
          <>
            <DataTable
              items={items}
              emptyMessage="Nenhuma conta encontrada."
              columns={[
                { key: 'owner', header: 'Conta Outlook', render: (item) => (
                  <div>
                    <p className="font-medium text-ink">{String(item.owner_email ?? '-')}</p>
                    <p className="font-mono text-xs text-slate-500">{String(item.id ?? '-')}</p>
                  </div>
                ) },
                { key: 'source', header: 'Origem', render: (item) => <StatusBadge value={item.source_system} /> },
                { key: 'sync', header: 'Sync', render: (item) => <StatusBadge value={item.sync_enabled ? 'enabled' : 'disabled'} /> },
                { key: 'team', header: 'Equipe', render: (item) => (
                  <div>
                    <p>{String(item.team_name ?? '-')}</p>
                    <p className="font-mono text-xs text-slate-500">{String(item.team_code ?? '-')}</p>
                  </div>
                ) },
                { key: 'sector', header: 'Setor', render: (item) => (
                  <div>
                    <p>{String(item.sector_name ?? '-')}</p>
                    <p className="font-mono text-xs text-slate-500">{String(item.sector_code ?? '-')}</p>
                  </div>
                ) },
                { key: 'org', header: 'Organização', render: (item) => <StatusBadge value={item.organization_resolution_status} /> },
                { key: 'current_access', header: 'Meu acesso nesta conta', render: (item) => {
                  const access = currentOperatorAccess(item);

                  return (
                    <div className="min-w-56 space-y-1 text-xs text-slate-600">
                      <div className="flex flex-wrap gap-1">
                        <StatusBadge value={access.can_read ? 'leitura' : 'sem leitura'} />
                        <StatusBadge value={access.can_operate ? 'operacao' : 'sem operacao'} />
                        {access.source === 'platform_admin' ? <span title="Acesso concedido por role técnica platform_admin." className="rounded bg-sky-100 px-2 py-0.5 font-medium text-sky-800">Global</span> : null}
                      </div>
                      <p>{operatorAccessReason(access)}</p>
                    </div>
                  );
                } },
                { key: 'panel_access', header: 'Login da Conta Outlook', render: (item) => (
                  <div className="min-w-40 space-y-1 text-xs text-slate-600">
                    <div className="flex flex-wrap gap-1">
                      <StatusBadge value={item.panel_access_enabled ? 'habilitado' : 'desabilitado'} />
                      <StatusBadge value={item.panel_access_status ?? 'active'} />
                    </div>
                    <p>Controla apenas se esta Conta Outlook pode entrar no painel via Entra ID.</p>
                  </div>
                ) },
                { key: 'calendar_profile', header: 'Perfil de calendário', render: (item) => {
                  const profile = calendarAccessProfile(item);

                  return (
                    <div className="min-w-52 space-y-1 text-xs text-slate-600">
                      <p className="font-medium text-ink">{profile.name}</p>
                      <p>{profile.code ?? 'sem perfil'}</p>
                    </div>
                  );
                } },
                { key: 'governance', header: 'Permissões efetivas', render: (item) => (
                  <div className="min-w-56 space-y-2 text-xs text-slate-600">
                    <GovernanceLine label="Leem" entries={governanceEntries(item, 'readers')} />
                    <GovernanceLine label="Editam" entries={governanceEntries(item, 'writers')} />
                  </div>
                ) },
                { key: 'last', header: 'Sync da conta', render: (item) => (
                  <div className="min-w-44 text-xs text-slate-600">
                    <p><span className="font-semibold text-ink">Válido:</span> {formatDate(item.last_successful_sync_at ?? item.last_synced_at)}</p>
                    <p><span className="font-semibold text-ink">Falha:</span> {formatDate(item.last_failed_sync_at)}</p>
                    <div className="mt-1 flex flex-wrap items-center gap-2">
                      <StatusBadge value={item.checkpoint_status ?? 'unknown'} />
                      {item.requires_resync ? <span className="rounded bg-amber-100 px-2 py-0.5 font-medium text-amber-800">requires_resync</span> : null}
                    </div>
                    {item.last_sync_error_code ? <p className="mt-1 font-mono text-[11px] text-rose-700">{String(item.last_sync_error_code)}</p> : null}
                  </div>
                ) },
                {
                  key: 'actions',
                  header: 'Ações',
                  render: (item) => {
                    const accountId = String(item.id ?? '');

                    if (!accountId) {
                      return '-';
                    }

                    return (
                      <div className="flex flex-wrap gap-2">
                        {canManageCalendarAccess ? (
                          <Button className="h-8 px-2" type="button" variant="secondary" disabled={accessMutation.isPending} onClick={() => setAccessAccountId(accountId)}>
                            Ajustar acesso
                          </Button>
                        ) : null}
                        <Button className="h-8 px-2" type="button" variant="secondary" disabled={action.isPending || !currentOperatorAccess(item).can_operate} onClick={() => runAccountAction('incremental', accountId)}>
                          Incremental
                        </Button>
                        <Button className="h-8 px-2" type="button" variant="secondary" disabled={action.isPending || !currentOperatorAccess(item).can_operate} onClick={() => runAccountAction('full', accountId)}>
                          Completa
                        </Button>
                        <Button className="h-8 px-2" type="button" variant="secondary" disabled={action.isPending || !currentOperatorAccess(item).can_operate} onClick={() => { setRangeInput({ starts_at: '', ends_at: '' }); setRangeAccountId(accountId); }}>
                          Intervalo
                        </Button>
                        <Button className="h-8 px-2" type="button" variant="danger" disabled={action.isPending || !currentOperatorAccess(item).can_operate} onClick={() => runAccountAction('recover', accountId)}>
                          Recuperar
                        </Button>
                      </div>
                    );
                  },
                },
              ]}
            />
            <Pagination page={pagination?.page ?? 1} lastPage={pagination?.last_page ?? 1} onPage={(page) => setFilters((current) => ({ ...current, page }))} />
          </>
        ) : null}
        {rangeAccountId ? (
          <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" role="dialog" aria-modal="true" aria-labelledby="sync-range-title">
            <section className="w-full max-w-xl rounded-md border border-border bg-surface p-5 shadow-panel">
              <div className="flex items-start justify-between gap-4">
                <div>
                  <h2 id="sync-range-title" className="text-base font-semibold text-ink">Sincronizar intervalo</h2>
                  <p className="mt-1 text-sm text-slate-600">
                    Conta {String(rangeAccount?.owner_email ?? '-')} <span className="font-mono text-xs">({rangeAccountId})</span>
                  </p>
                </div>
                <Button type="button" variant="secondary" onClick={() => setRangeAccountId(null)}>Fechar</Button>
              </div>
              <div className="mt-4 grid gap-3 sm:grid-cols-2">
                <label className="text-sm font-semibold text-ink">
                  Início
                  <input
                    className="mt-1 h-10 w-full rounded-md border border-border px-3 text-sm"
                    type="datetime-local"
                    value={rangeInput.starts_at}
                    onChange={(event) => setRangeInput((current) => ({ ...current, starts_at: event.target.value }))}
                  />
                </label>
                <label className="text-sm font-semibold text-ink">
                  Fim
                  <input
                    className="mt-1 h-10 w-full rounded-md border border-border px-3 text-sm"
                    type="datetime-local"
                    value={rangeInput.ends_at}
                    onChange={(event) => setRangeInput((current) => ({ ...current, ends_at: event.target.value }))}
                  />
                </label>
              </div>
              <p className="mt-3 text-sm text-slate-600">A ação cria um job de sync range apenas para a conta selecionada e atualiza a lista após o aceite da Admin API.</p>
              <div className="mt-5 flex justify-end gap-2">
                <Button type="button" variant="secondary" onClick={() => setRangeAccountId(null)}>Cancelar</Button>
                <Button type="button" disabled={action.isPending || !rangeInput.starts_at || !rangeInput.ends_at} onClick={() => submitRange()}>
                  Executar intervalo
                </Button>
              </div>
            </section>
          </div>
        ) : null}
        {accessAccountId ? (
          <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" role="dialog" aria-modal="true" aria-labelledby="calendar-access-title">
            <section className="w-full max-w-xl rounded-md border border-border bg-surface p-5 shadow-panel">
              <div className="flex items-start justify-between gap-4">
                <div>
                  <h2 id="calendar-access-title" className="text-base font-semibold text-ink">Editar login e perfil da Conta Outlook</h2>
                  <p className="mt-1 text-sm text-slate-600">
                    Conta {String(accessAccount?.owner_email ?? '-')} <span className="font-mono text-xs">({accessAccountId})</span>
                  </p>
                </div>
                <Button type="button" variant="secondary" onClick={() => setAccessAccountId(null)}>Fechar</Button>
              </div>
              <form className="mt-4 space-y-3" onSubmit={submitCalendarAccess}>
                <label className="flex items-center gap-2 text-sm font-semibold text-ink">
                  <input name="panel_access_enabled" type="checkbox" defaultChecked={accessAccount?.panel_access_enabled === true} />
                  Permitir login no painel para esta Conta Outlook
                </label>
                <label className="block text-sm font-semibold text-ink">
                  Status do acesso
                  <select name="panel_access_status" className="mt-1 h-10 w-full rounded-md border border-border px-3 text-sm" defaultValue={String(accessAccount?.panel_access_status ?? 'active')}>
                    <option value="active">Ativo</option>
                    <option value="disabled">Desativado</option>
                  </select>
                </label>
                <label className="block text-sm font-semibold text-ink">
                  Perfil de calendário
                  <select name="calendar_access_profile" className="mt-1 h-10 w-full rounded-md border border-border px-3 text-sm" defaultValue={String(calendarAccessProfile(accessAccount ?? {}).code ?? '')}>
                    <option value="">Sem perfil</option>
                    {calendarProfiles.map((item) => <option key={item.code} value={item.code}>{item.name}</option>)}
                  </select>
                </label>
                <label className="block text-sm font-semibold text-ink">
                  Notas de acesso
                  <textarea name="panel_access_notes" className="mt-1 min-h-24 w-full rounded-md border border-border px-3 py-2 text-sm" defaultValue={String(accessAccount?.panel_access_notes ?? '')} />
                </label>
                <p className="text-sm text-slate-600">
                  Este perfil será aplicado quando esta Conta Outlook entrar no painel via Entra ID. Roles técnicas locais não são configuradas aqui.
                </p>
                <dl className="grid gap-2 rounded-md border border-border bg-slate-50 p-3 text-xs text-slate-600 sm:grid-cols-2">
                  <div>
                    <dt className="font-semibold text-ink">Perfil atual</dt>
                    <dd>{calendarAccessProfile(accessAccount ?? {}).name}</dd>
                  </div>
                  <div>
                    <dt className="font-semibold text-ink">Última alteração</dt>
                    <dd>{formatDate(accessAccount?.updated_at)}</dd>
                  </div>
                  <div>
                    <dt className="font-semibold text-ink">Objeto Entra</dt>
                    <dd className="break-all">{String(accessAccount?.entra_object_id ?? '-')}</dd>
                  </div>
                  <div>
                    <dt className="font-semibold text-ink">Tenant Entra</dt>
                    <dd className="break-all">{String(accessAccount?.entra_tenant_id ?? '-')}</dd>
                  </div>
                </dl>
                <p className="text-xs text-slate-500">Ao salvar, apenas esta linha de calendar_accounts é atualizada; perfis são referências compartilhadas.</p>
                <div className="flex justify-end gap-2">
                  <Button type="button" variant="secondary" onClick={() => setAccessAccountId(null)}>Cancelar</Button>
                  <Button type="submit" disabled={accessMutation.isPending}>Salvar acesso</Button>
                </div>
              </form>
            </section>
          </div>
        ) : null}
      </div>
    </>
  );

  function runAccountAction(type: 'full' | 'incremental' | 'recover', accountId: string) {
    const labels = {
      full: 'sincronização completa',
      incremental: 'sincronização incremental',
      recover: 'recuperação da conta',
    };

    if (window.confirm(`Confirmar ${labels[type]}?`)) {
      action.mutate({ type, accountId });
    }
  }

  function submitRange() {
    if (!rangeAccountId) return;

    action.mutate({
      type: 'range',
      accountId: rangeAccountId,
      starts_at: new Date(rangeInput.starts_at).toISOString(),
      ends_at: new Date(rangeInput.ends_at).toISOString(),
    });
    setRangeAccountId(null);
  }

  function submitCalendarAccess(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();

    if (!accessAccountId) {
      return;
    }

    const form = new FormData(event.currentTarget);
    accessMutation.mutate({
      accountId: accessAccountId,
      panel_access_enabled: form.get('panel_access_enabled') === 'on',
      panel_access_status: String(form.get('panel_access_status') ?? 'active') === 'disabled' ? 'disabled' : 'active',
      calendar_access_profile: String(form.get('calendar_access_profile') ?? '') || null,
      panel_access_notes: String(form.get('panel_access_notes') ?? '').trim() || null,
    });
  }
}

type AccountAccess = {
  calendar_account_id?: string;
  owner_email?: string;
  can_read?: boolean;
  can_write?: boolean;
  read_sources?: string[];
  write_sources?: string[];
};

type CurrentOperatorAccess = {
  can_read: boolean;
  can_operate: boolean;
  reason: string;
  source: string;
};

function calendarAccessProfile(item: Record<string, unknown>): { code: string | null; name: string } {
  const profile = item.calendar_access_profile as { code?: string | null; name?: string } | undefined;

  return {
    code: profile?.code ?? null,
    name: profile?.name ?? 'Sem perfil de calendário',
  };
}

function currentOperatorAccess(item: Record<string, unknown>): CurrentOperatorAccess {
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

function operatorAccessReason(access: CurrentOperatorAccess): string {
  if (access.source === 'platform_admin') {
    return 'Você tem acesso global porque está logado como platform_admin.';
  }

  return access.reason;
}

function governanceEntries(item: Record<string, unknown>, key: 'readers' | 'writers'): AccountAccess[] {
  const governance = item.admin_governance as { readers?: AccountAccess[]; writers?: AccountAccess[] } | undefined;

  return governance?.[key] ?? [];
}

function GovernanceLine({ label, entries }: { label: string; entries: AccountAccess[] }) {
  const visible = entries.slice(0, 3);
  const remainder = entries.length - visible.length;

  return (
    <div>
      <span className="font-semibold text-ink">{label}: </span>
      {visible.length === 0 ? <span>-</span> : visible.map((entry, index) => (
        <span key={`${label}-${entry.calendar_account_id ?? index}`}>
          {entry.owner_email ?? '-'}
          <span className="text-slate-400"> ({sourceLabels(label === 'Editam' ? entry.write_sources : entry.read_sources)})</span>
          {index < visible.length - 1 ? ', ' : ''}
        </span>
      ))}
      {remainder > 0 ? <span> +{remainder}</span> : null}
    </div>
  );
}

function sourceLabels(sources?: string[]) {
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

function isCalendarProfileCode(code: string): boolean {
  return !['platform_admin', 'security_admin', 'sync_operator', 'operations_viewer', 'platform_admin_all'].includes(code)
    && !code.startsWith('platform_');
}

function formatDate(value: unknown): string {
  return formatOperationalDateTime(value);
}

function Pagination({ page, lastPage, onPage }: { page: number; lastPage: number; onPage: (page: number) => void }) {
  return (
    <div className="flex items-center justify-end gap-2">
      <Button variant="secondary" disabled={page <= 1} onClick={() => onPage(page - 1)}>Anterior</Button>
      <span className="text-sm text-slate-600">Página {page} de {lastPage}</span>
      <Button variant="secondary" disabled={page >= lastPage} onClick={() => onPage(page + 1)}>Próxima</Button>
    </div>
  );
}
