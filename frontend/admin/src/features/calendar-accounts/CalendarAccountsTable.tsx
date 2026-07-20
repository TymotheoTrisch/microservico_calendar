import { CalendarRange, Edit3, Power, RefreshCw, RotateCcw } from 'lucide-react';
import { currentOperatorAccess, calendarAccessProfile } from '../calendarAccounts/accountAccess';
import { ActionMenu, ActionMenuItem } from '../../shared/components/ActionMenu';
import { DataTable } from '../../shared/components/DataTable';
import { StatusBadge } from '../../shared/components/StatusBadge';
import { formatCalendarAccountDate } from './calendarAccountFormatters';
import type { CalendarAccountActionType, CalendarAccountItem } from './calendarAccountTypes';

type CalendarAccountsTableProps = {
  items: CalendarAccountItem[];
  canManageCalendarAccess: boolean;
  isActionPending: boolean;
  isAccessPending: boolean;
  isFetching: boolean;
  onEditAccess: (accountId: string) => void;
  onRunAction: (type: CalendarAccountActionType, accountId: string) => void;
  onOpenRange: (accountId: string) => void;
  onToggleSync: (account: CalendarAccountItem, nextSyncEnabled: boolean) => void;
};

export function CalendarAccountsTable({
  canManageCalendarAccess,
  isAccessPending,
  isActionPending,
  isFetching,
  items,
  onEditAccess,
  onOpenRange,
  onRunAction,
  onToggleSync,
}: CalendarAccountsTableProps) {
  return (
    <DataTable
      items={items}
      emptyMessage="Nenhuma conta encontrada."
      columns={[
        {
          key: 'owner',
          header: 'Conta Outlook',
          sortValue: (item) => String(item.owner_email ?? ''),
          render: (item) => (
            <div>
              <p className="font-medium text-ink">{String(item.owner_email ?? '-')}</p>
              <p className="text-xs text-slate-500">Conta geral da plataforma</p>
            </div>
          ),
        },
        {
          key: 'access',
          header: 'Acesso no painel',
          sortValue: (item) => calendarAccessProfile(item).name,
          render: (item) => {
            const profile = calendarAccessProfile(item);

            return (
              <div className="min-w-52 space-y-1 text-xs text-slate-600">
                <p className="font-medium text-ink">{profile.name}</p>
                <p>{profile.code ?? 'sem perfil'}</p>
                <div className="flex flex-wrap gap-1">
                  <StatusBadge value={item.panel_access_enabled ? 'login habilitado' : 'login desabilitado'} />
                </div>
              </div>
            );
          },
        },
        {
          key: 'sync',
          header: 'Sincronização',
          sortValue: (item) => String(item.last_successful_sync_at ?? item.last_synced_at ?? ''),
          render: (item) => (
            <div className="min-w-44 space-y-1 text-xs text-slate-600">
              <div className="flex flex-wrap gap-1">
                <StatusBadge value={item.sync_enabled ? 'sync habilitado' : 'sync desabilitado'} />
                <StatusBadge value={item.checkpoint_status ?? 'unknown'} />
              </div>
              <p>{formatCalendarAccountDate(item.last_successful_sync_at ?? item.last_synced_at)}</p>
              {item.requires_resync ? <p className="font-medium text-amber-700">requer resync</p> : null}
            </div>
          ),
        },
        {
          key: 'organization',
          header: 'Organização',
          sortValue: (item) => String(item.team_name ?? item.team_code ?? ''),
          render: (item) => (
            <div className="min-w-44 text-xs text-slate-600">
              <p>{String(item.team_name ?? item.team_code ?? '-')}</p>
              <p>{String(item.sector_name ?? item.sector_code ?? '-')}</p>
              <div className="mt-1">
                <StatusBadge value={item.organization_resolution_status} title={organizationDiagnosticTitle(item)} />
              </div>
            </div>
          ),
        },
        {
          key: 'actions',
          header: 'Ações',
          sortable: false,
          render: (item) => {
            const accountId = String(item.id ?? '');

            if (!accountId) {
              return '-';
            }

            return (
              <ActionMenu label={`Ações da conta ${String(item.owner_email ?? '')}`}>
                {canManageCalendarAccess ? (
                  <ActionMenuItem icon={Edit3} disabled={isAccessPending || isFetching} onClick={() => onEditAccess(accountId)}>
                    Editar cadastro
                  </ActionMenuItem>
                ) : null}
                {canManageCalendarAccess ? (
                  <ActionMenuItem icon={Power} disabled={isAccessPending || isFetching} onClick={() => onToggleSync(item, !item.sync_enabled)}>
                    {item.sync_enabled ? 'Desativar sync' : 'Reativar sync'}
                  </ActionMenuItem>
                ) : null}
                <ActionMenuItem icon={RefreshCw} disabled={isActionPending || !currentOperatorAccess(item).can_operate} onClick={() => onRunAction('incremental', accountId)}>
                  Incremental
                </ActionMenuItem>
                <ActionMenuItem icon={RotateCcw} disabled={isActionPending || !currentOperatorAccess(item).can_operate} onClick={() => onRunAction('full', accountId)}>
                  Completa
                </ActionMenuItem>
                <ActionMenuItem icon={CalendarRange} disabled={isActionPending || !currentOperatorAccess(item).can_operate} onClick={() => onOpenRange(accountId)}>
                  Intervalo
                </ActionMenuItem>
                <ActionMenuItem
                  danger
                  description="Reprocessa checkpoints e agenda a recuperação quando a conta ficou inconsistente após falhas de sincronização."
                  icon={RotateCcw}
                  disabled={isActionPending || !currentOperatorAccess(item).can_operate}
                  onClick={() => onRunAction('recover', accountId)}
                >
                  Recuperar sync
                </ActionMenuItem>
              </ActionMenu>
            );
          },
        },
      ]}
    />
  );
}

type OrganizationDiagnostics = {
  code: string;
  message: string;
  team_groups: Array<{ id: string; name: string }>;
  sector_groups: Array<{ id: string; name: string }>;
};

function organizationDiagnostics(item: CalendarAccountItem): OrganizationDiagnostics | null {
  const value = item.organization_diagnostics;

  if (!value || typeof value !== 'object' || Array.isArray(value)) return null;
  const diagnostics = value as Record<string, unknown>;
  if (diagnostics.code === 'resolved' || typeof diagnostics.message !== 'string') return null;

  return {
    code: String(diagnostics.code ?? ''),
    message: diagnostics.message,
    team_groups: diagnosticGroups(diagnostics.team_groups),
    sector_groups: diagnosticGroups(diagnostics.sector_groups),
  };
}

function diagnosticGroups(value: unknown): Array<{ id: string; name: string }> {
  if (!Array.isArray(value)) return [];

  return value.flatMap((group) => {
    if (!group || typeof group !== 'object' || Array.isArray(group)) return [];
    const candidate = group as Record<string, unknown>;
    const id = String(candidate.id ?? '');
    return id ? [{ id, name: String(candidate.name ?? id) }] : [];
  });
}

function organizationDiagnosticTitle(item: CalendarAccountItem): string | undefined {
  const diagnostics = organizationDiagnostics(item);
  if (!diagnostics) return undefined;

  const groups = [
    ...diagnostics.team_groups.map((group) => `Equipe: ${group.name} (${group.id})`),
    ...diagnostics.sector_groups.map((group) => `Setor: ${group.name} (${group.id})`),
  ];

  return [diagnostics.message, ...groups].join('\n');
}
