import { FormEvent, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Plus, RefreshCw } from 'lucide-react';
import { adminApi } from '../api/adminApi';
import { hasPermission } from '../auth/permissions';
import { useAuth } from '../auth/useAuth';
import { calendarAccessProfile, isCalendarProfileCode } from '../features/calendarAccounts/accountAccess';
import { CalendarAccountAccessDialog } from '../features/calendar-accounts/CalendarAccountAccessDialog';
import { CalendarAccountRangeDialog } from '../features/calendar-accounts/CalendarAccountRangeDialog';
import { CalendarAccountsFilters } from '../features/calendar-accounts/CalendarAccountsFilters';
import { CalendarAccountsTable } from '../features/calendar-accounts/CalendarAccountsTable';
import { CreateCalendarAccountDialog } from '../features/calendar-accounts/CreateCalendarAccountDialog';
import {
  accountEmailOptions,
  activeCalendarAccountFilterCount,
  formatCalendarAccountDate,
} from '../features/calendar-accounts/calendarAccountFormatters';
import type { CalendarAccountActionType, CalendarAccountItem } from '../features/calendar-accounts/calendarAccountTypes';
import { DataListToolbar } from '../shared/components/DataListToolbar';
import { ErrorState, LoadingState } from '../shared/components/States';
import { Button } from '../shared/components/ui/Button';
import { ExportButtons } from '../shared/components/ExportButtons';
import { Pagination } from '../shared/components/Pagination';
import { PageHeader } from '../shared/components/PageHeader';
import { organizationSelectOptions } from '../shared/utils/organizationOptions';
import type { AdminListFilters } from '../types/admin';

const defaultFilters: AdminListFilters = { page: 1, per_page: 25, status: 'active' };

export function CalendarAccountsPage() {
  const { user } = useAuth();
  const canManageCalendarAccess = hasPermission(user?.permissions, 'admin.calendar_access.manage');
  const [filters, setFilters] = useState<AdminListFilters>(defaultFilters);
  const [filtersOpen, setFiltersOpen] = useState(false);
  const [rangeAccountId, setRangeAccountId] = useState<string | null>(null);
  const [accessAccountId, setAccessAccountId] = useState<string | null>(null);
  const [createOpen, setCreateOpen] = useState(false);
  const [rangeInput, setRangeInput] = useState({ starts_at: '', ends_at: '' });
  const [feedback, setFeedback] = useState<string | null>(null);
  const queryClient = useQueryClient();

  const query = useQuery({
    queryKey: ['admin-calendar-accounts', filters],
    queryFn: () => adminApi.calendarAccounts(filters),
    refetchOnWindowFocus: 'always',
    staleTime: 15000,
  });
  const organizationQuery = useQuery({
    queryKey: ['admin-calendar-accounts-organization-options'],
    queryFn: () => adminApi.organization({ per_page: 100 }),
    staleTime: 5 * 60 * 1000,
  });
  const accountOptionsQuery = useQuery({
    queryKey: ['admin-calendar-accounts-email-options'],
    queryFn: () => adminApi.calendarAccountOptions({ per_page: 100 }),
    staleTime: 5 * 60 * 1000,
  });
  const accessProfilesQuery = useQuery({
    queryKey: ['admin-calendar-access-profiles'],
    queryFn: adminApi.calendarAccessProfiles,
    enabled: canManageCalendarAccess && (accessAccountId !== null || createOpen),
    staleTime: 30000,
  });

  const action = useMutation({
    mutationFn: (input: { type: CalendarAccountActionType | 'range'; accountId: string; starts_at?: string; ends_at?: string }) => {
      if (input.type === 'full') return adminApi.syncAccountFull(input.accountId);
      if (input.type === 'incremental') return adminApi.syncAccountIncremental(input.accountId);
      if (input.type === 'recover') return adminApi.recoverAccount(input.accountId);
      return adminApi.syncAccountRange(input.accountId, { starts_at: input.starts_at ?? '', ends_at: input.ends_at ?? '' });
    },
    onSuccess: async (result) => {
      setFeedback(`${result.operation}: ${result.status}. ${result.sync_job_id ? `Trabalho ${result.sync_job_id}.` : ''} ${result.next_step ?? ''}`);
      await queryClient.invalidateQueries({ queryKey: ['admin-calendar-accounts'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-sync-status'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-jobs'] });
    },
  });
  const accessMutation = useMutation({
    mutationFn: (input: {
      accountId: string;
      sync_enabled: boolean;
      panel_access_enabled: boolean;
      calendar_access_profile: string;
      panel_access_notes: string | null;
    }) => adminApi.updateCalendarAccountRegistration(input.accountId, input),
    onSuccess: async (result) => {
      setFeedback(String(result.message ?? 'Apenas esta conta foi atualizada.'));
      setAccessAccountId(null);
      await queryClient.invalidateQueries({ queryKey: ['admin-calendar-accounts'] });
    },
  });
  const createMutation = useMutation({
    mutationFn: adminApi.createCalendarAccount,
    onSuccess: async (result) => {
      setFeedback(String(result.message ?? 'Conta Outlook cadastrada.'));
      setCreateOpen(false);
      await queryClient.invalidateQueries({ queryKey: ['admin-calendar-accounts'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-sync-status'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-jobs'] });
    },
  });

  const items = useMemo(() => query.data?.items ?? [], [query.data?.items]);
  const pagination = query.data?.pagination;
  const rangeAccount = useMemo(() => items.find((item) => String(item.id ?? '') === rangeAccountId), [items, rangeAccountId]);
  const accessAccount = useMemo(() => items.find((item) => String(item.id ?? '') === accessAccountId), [items, accessAccountId]);
  const ownerEmailOptions = useMemo(() => accountEmailOptions(accountOptionsQuery.data), [accountOptionsQuery.data]);
  const teams = useMemo(() => organizationSelectOptions(organizationQuery.data?.teams, 'team_code', 'team_name'), [organizationQuery.data?.teams]);
  const sectors = useMemo(() => organizationSelectOptions(organizationQuery.data?.sectors, 'sector_code', 'sector_name'), [organizationQuery.data?.sectors]);
  const calendarProfiles = useMemo(
    () => (accessProfilesQuery.data ?? []).filter((profile) => isCalendarProfileCode(profile.code) && profile.enabled !== false),
    [accessProfilesQuery.data],
  );
  const activeFiltersCount = activeCalendarAccountFilterCount(filters);

  return (
    <>
      <PageHeader
        title="Contas de calendário"
        description="Governança operacional das mailboxes Outlook, snapshots locais e ações de sync por conta."
        actions={canManageCalendarAccess ? (
          <Button type="button" onClick={() => setCreateOpen(true)}>
            <Plus className="h-4 w-4" />
            Cadastrar conta
          </Button>
        ) : null}
      />
      <div className="space-y-4">
        <DataListToolbar
          search={filters.search ?? ''}
          activeFiltersCount={activeFiltersCount}
          onSearchChange={(search) => setFilters((current) => ({ ...current, search: search || undefined, page: 1 }))}
          onClearSearch={() => setFilters((current) => ({ ...current, search: undefined, page: 1 }))}
          onOpenFilters={() => setFiltersOpen(true)}
          actions={(
            <>
              <ExportButtons
                items={items}
                fileName="contas-outlook"
                columns={[
                  { key: 'owner', header: 'Conta Outlook', value: (item) => String(item.owner_email ?? '') },
                  { key: 'profile', header: 'Perfil', value: (item) => calendarAccessProfile(item).name },
                  { key: 'sync', header: 'Sincronização', value: (item) => item.sync_enabled === true ? 'Habilitada' : 'Desabilitada' },
                  { key: 'team', header: 'Equipe', value: (item) => String(item.team_name ?? item.team_code ?? '') },
                  { key: 'sector', header: 'Setor', value: (item) => String(item.sector_name ?? item.sector_code ?? '') },
                  { key: 'updated', header: 'Última sincronização', value: (item) => formatCalendarAccountDate(item.last_successful_sync_at ?? item.last_synced_at) },
                ]}
              />
              <Button type="button" variant="secondary" disabled={query.isFetching} onClick={() => void query.refetch()}>
                <RefreshCw className={query.isFetching ? 'h-4 w-4 animate-spin' : 'h-4 w-4'} />
                {query.isFetching ? 'Atualizando...' : 'Atualizar lista'}
              </Button>
            </>
          )}
        />
        {query.isLoading ? <LoadingState label="Carregando contas..." /> : null}
        {query.isError ? <ErrorState message={query.error.message} /> : null}
        {action.isError ? <ErrorState message={action.error.message} /> : null}
        {accessMutation.isError ? <ErrorState message={accessMutation.error.message} /> : null}
        {createMutation.isError ? <ErrorState message={createMutation.error.message} /> : null}
        {feedback ? <div className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700">{feedback}</div> : null}
        {query.data ? (
          <>
            <CalendarAccountsTable
              items={items}
              canManageCalendarAccess={canManageCalendarAccess}
              isActionPending={action.isPending}
              isAccessPending={accessMutation.isPending}
              isFetching={query.isFetching}
              onEditAccess={(accountId) => void openAccessDialog(accountId)}
              onRunAction={runAccountAction}
              onOpenRange={(accountId) => {
                setRangeInput({ starts_at: '', ends_at: '' });
                setRangeAccountId(accountId);
              }}
              onToggleSync={updateSyncFromMenu}
            />
            <Pagination
              page={pagination?.page ?? 1}
              lastPage={pagination?.last_page ?? 1}
              perPage={pagination?.per_page ?? filters.per_page}
              total={pagination?.total}
              onPage={(page) => setFilters((current) => ({ ...current, page }))}
              onPerPage={(per_page) => setFilters((current) => ({ ...current, per_page, page: 1 }))}
            />
          </>
        ) : null}
        {rangeAccountId ? (
          <CalendarAccountRangeDialog
            account={rangeAccount}
            accountId={rangeAccountId}
            input={rangeInput}
            isPending={action.isPending}
            onChange={setRangeInput}
            onClose={() => setRangeAccountId(null)}
            onSubmit={submitRange}
          />
        ) : null}
        {accessAccountId ? (
          <CalendarAccountAccessDialog
            account={accessAccount}
            accountId={accessAccountId}
            calendarProfiles={calendarProfiles}
            isSaving={accessMutation.isPending}
            onClose={() => setAccessAccountId(null)}
            onSubmit={submitCalendarAccess}
          />
        ) : null}
        {createOpen ? (
          <CreateCalendarAccountDialog
            profiles={calendarProfiles}
            isLoadingProfiles={accessProfilesQuery.isLoading}
            isSaving={createMutation.isPending}
            onClose={() => setCreateOpen(false)}
            onSubmit={(input) => createMutation.mutate(input)}
          />
        ) : null}
      </div>
      {filtersOpen ? (
        <CalendarAccountsFilters
          filters={filters}
          ownerEmailOptions={ownerEmailOptions}
          teams={teams}
          sectors={sectors}
          onChange={setFilters}
          onClose={() => setFiltersOpen(false)}
        />
      ) : null}
    </>
  );

  function runAccountAction(type: CalendarAccountActionType, accountId: string) {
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

  async function openAccessDialog(accountId: string) {
    await query.refetch();
    setAccessAccountId(accountId);
  }

  function submitCalendarAccess(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();

    if (!accessAccountId) {
      return;
    }

    const form = new FormData(event.currentTarget);
    const nextSyncEnabled = form.get('sync_enabled') === 'on';

    if (accessAccount && accessAccount.sync_enabled !== nextSyncEnabled && !confirmSyncChange(accessAccount, nextSyncEnabled)) {
      return;
    }

    accessMutation.mutate({
      accountId: accessAccountId,
      sync_enabled: nextSyncEnabled,
      panel_access_enabled: form.get('panel_access_enabled') === 'on',
      calendar_access_profile: String(form.get('calendar_access_profile') ?? '').trim(),
      panel_access_notes: String(form.get('panel_access_notes') ?? '').trim() || null,
    });
  }

  function updateSyncFromMenu(account: CalendarAccountItem, nextSyncEnabled: boolean) {
    const accountId = String(account.id ?? '');

    if (!accountId || !confirmSyncChange(account, nextSyncEnabled)) {
      return;
    }

    accessMutation.mutate({
      accountId,
      sync_enabled: nextSyncEnabled,
      panel_access_enabled: account.panel_access_enabled === true,
      calendar_access_profile: String(calendarAccessProfile(account).code ?? ''),
      panel_access_notes: String(account.panel_access_notes ?? '').trim() || null,
    });
  }

  function confirmSyncChange(account: CalendarAccountItem, nextSyncEnabled: boolean): boolean {
    const ownerEmail = String(account.owner_email ?? 'esta conta');
    const actionLabel = nextSyncEnabled ? 'reativar a sincronização operacional' : 'desativar a sincronização operacional';
    const firstConfirmation = window.confirm(`Confirma ${actionLabel} da conta ${ownerEmail}?`);

    if (!firstConfirmation) {
      return false;
    }

    return window.confirm(`Confirma novamente? Esta ação altera se ${ownerEmail} participa dos jobs automáticos de sincronização.`);
  }
}
