import { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Plus } from 'lucide-react';
import { adminApi } from '../api/adminApi';
import { SecurityRoleDialog } from '../features/security-roles/SecurityRoleDialog';
import { SecurityRolesFilters } from '../features/security-roles/SecurityRolesFilters';
import { SecurityRolesTable } from '../features/security-roles/SecurityRolesTable';
import { securityRoleColumns } from '../features/security-roles/securityRoleColumns';
import {
  emptySecurityRoleFilters,
  emptySecurityRoleProfile,
  profileActiveFiltersCount,
  profileHasScope,
  profileSearchText,
  profileToInput,
} from '../features/security-roles/securityRoleFormatters';
import type { CalendarProfileFormInput, SecurityRoleDialogState } from '../features/security-roles/securityRoleTypes';
import { DataListToolbar } from '../shared/components/DataListToolbar';
import type { DataTableSort } from '../shared/components/DataTable';
import { Pagination } from '../shared/components/Pagination';
import { PageHeader } from '../shared/components/PageHeader';
import { ErrorState, LoadingState } from '../shared/components/States';
import { Button } from '../shared/components/ui/Button';
import { sortTableItems } from '../shared/utils/tableSort';
import type { AdminCalendarAccessProfile } from '../types/admin';

const pageSizeOptions = [15, 25, 50, 100];

export function SecurityRolesPage() {
  const queryClient = useQueryClient();
  const profilesQuery = useQuery({ queryKey: ['admin-calendar-access-profiles'], queryFn: adminApi.calendarAccessProfiles });
  const [dialog, setDialog] = useState<SecurityRoleDialogState | null>(null);
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(25);
  const [sort, setSort] = useState<DataTableSort>({ key: 'name', direction: 'asc' });
  const [filtersOpen, setFiltersOpen] = useState(false);
  const [profileFilters, setProfileFilters] = useState(emptySecurityRoleFilters);

  const saveProfileMutation = useMutation({
    mutationFn: (input: CalendarProfileFormInput) => {
      if (dialog?.mode === 'edit' && dialog.profile.id) {
        return adminApi.updateCalendarAccessProfile(dialog.profile.id, input);
      }

      return adminApi.createCalendarAccessProfile(input);
    },
    onSuccess: async () => {
      setDialog(null);
      await queryClient.invalidateQueries({ queryKey: ['admin-calendar-access-profiles'] });
    },
  });

  const statusMutation = useMutation({
    mutationFn: ({ profile, enabled }: { profile: AdminCalendarAccessProfile; enabled: boolean }) => {
      if (!profile.id) throw new Error('Perfil sem identificador.');
      return adminApi.updateCalendarAccessProfile(profile.id, { ...profileToInput(profile), enabled });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['admin-calendar-access-profiles'] });
    },
  });

  const columns = useMemo(
    () => securityRoleColumns(
      statusMutation.isPending,
      (profile) => setDialog({ mode: 'edit', profile }),
      (profile, enabled) => statusMutation.mutate({ profile, enabled }),
    ),
    [statusMutation],
  );
  const filteredProfiles = useMemo(() => {
    const term = search.trim().toLowerCase();
    const items = profilesQuery.data ?? [];

    if (term === '') return items;

    return items.filter((item) => [
      profileSearchText(item),
    ].some((value) => String(value ?? '').toLowerCase().includes(term)));
  }, [profilesQuery.data, search]);
  const filteredByModal = useMemo(() => {
    return filteredProfiles.filter((item) => {
      if (profileFilters.status === 'enabled' && item.enabled === false) return false;
      if (profileFilters.status === 'disabled' && item.enabled !== false) return false;
      if (profileFilters.scope !== '' && !profileHasScope(item, profileFilters.scope)) return false;
      return true;
    });
  }, [filteredProfiles, profileFilters]);
  const sortedProfiles = useMemo(() => {
    const column = columns.find((item) => item.key === sort.key);
    if (!column) return filteredByModal;

    return sortTableItems(filteredByModal, (item) => column.sortValue?.(item) ?? item[sort.key as keyof AdminCalendarAccessProfile] as string | number | null | undefined, sort.direction);
  }, [columns, filteredByModal, sort]);
  const lastPage = Math.max(1, Math.ceil(sortedProfiles.length / perPage));
  const currentPage = Math.min(page, lastPage);
  const pagedProfiles = sortedProfiles.slice((currentPage - 1) * perPage, currentPage * perPage);
  const mutationError = saveProfileMutation.error instanceof Error ? saveProfileMutation.error.message : null;
  const statusError = statusMutation.error instanceof Error ? statusMutation.error.message : null;
  const activeFiltersCount = profileActiveFiltersCount(profileFilters);

  return (
    <>
      <PageHeader
        title="Perfis de calendario"
        description="Perfis funcionais que definem leitura e operacao por propria conta, equipe, setor ou acesso global."
        actions={(
          <Button type="button" onClick={() => setDialog({ mode: 'create', profile: emptySecurityRoleProfile })}>
            <Plus className="h-4 w-4" />
            Novo perfil
          </Button>
        )}
      />
      <div className="space-y-4">
        <DataListToolbar
          search={search}
          activeFiltersCount={activeFiltersCount}
          searchPlaceholder="Buscar por nome, código, descrição, escopo, status ou uso..."
          onSearchChange={(value) => {
            setSearch(value);
            setPage(1);
          }}
          onClearSearch={() => {
            setSearch('');
            setPage(1);
          }}
          onOpenFilters={() => setFiltersOpen(true)}
        />

        {profilesQuery.isLoading ? <LoadingState label="Carregando perfis de calendario..." /> : null}
        {profilesQuery.isError ? <ErrorState message={profilesQuery.error.message} /> : null}
        {statusError ? <ErrorState message={statusError} /> : null}

        <section className="space-y-3">
          <SecurityRolesTable
            items={pagedProfiles}
            sort={sort}
            statusPending={statusMutation.isPending}
            onEdit={(profile) => setDialog({ mode: 'edit', profile })}
            onSortChange={(nextSort) => {
              setSort(nextSort);
              setPage(1);
            }}
            onStatusChange={(profile, enabled) => statusMutation.mutate({ profile, enabled })}
          />
          <Pagination
            page={currentPage}
            lastPage={lastPage}
            total={sortedProfiles.length}
            perPage={perPage}
            onPage={setPage}
            onPerPage={(value) => {
              setPerPage(pageSizeOptions.includes(value) ? value : 25);
              setPage(1);
            }}
          />
        </section>
      </div>

      {dialog ? (
        <SecurityRoleDialog
          mode={dialog.mode}
          profile={dialog.profile}
          isSaving={saveProfileMutation.isPending}
          error={mutationError}
          onClose={() => {
            saveProfileMutation.reset();
            setDialog(null);
          }}
          onSubmit={(input) => saveProfileMutation.mutate(input)}
        />
      ) : null}

      {filtersOpen ? (
        <SecurityRolesFilters
          filters={profileFilters}
          onChange={(nextFilters) => {
            setProfileFilters(nextFilters);
            setPage(1);
          }}
          onClear={() => {
            setProfileFilters(emptySecurityRoleFilters);
            setPage(1);
          }}
          onClose={() => setFiltersOpen(false)}
        />
      ) : null}
    </>
  );
}
