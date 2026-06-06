import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Ban } from 'lucide-react';
import { adminApi } from '../api/adminApi';
import { DataTable } from '../shared/components/DataTable';
import { PageHeader } from '../shared/components/PageHeader';
import { StatusBadge } from '../shared/components/StatusBadge';
import { formatOperationalDateTime } from '../shared/formatters/dateTime';
import { ErrorState, LoadingState } from '../shared/components/States';
import { Button } from '../shared/components/ui/Button';

export function SecuritySessionsPage() {
  const queryClient = useQueryClient();
  const query = useQuery({ queryKey: ['admin-security-sessions'], queryFn: adminApi.securitySessions });
  const revokeMutation = useMutation({
    mutationFn: adminApi.revokeSecuritySession,
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['admin-security-sessions'] }),
  });

  return (
    <>
      <PageHeader title="Sessoes administrativas" description="Sessoes persistidas do painel com revogacao operacional." />
      <div className="space-y-4">
        {query.isLoading ? <LoadingState label="Carregando sessoes..." /> : null}
        {query.isError ? <ErrorState message={query.error.message} /> : null}
        {revokeMutation.isError ? <ErrorState message={revokeMutation.error.message} /> : null}
        <DataTable
          items={query.data ?? []}
          emptyMessage="Nenhuma sessao administrativa encontrada."
          columns={[
            { key: 'user', header: 'Usuario', render: (item) => <div><p className="font-medium text-ink">{item.user_email ?? '-'}</p><p className="text-xs text-slate-500">{item.id}</p></div> },
            { key: 'status', header: 'Status', render: (item) => <StatusBadge value={item.revoked_at ? 'revoked' : item.expires_at && new Date(item.expires_at).getTime() < Date.now() ? 'expired' : 'active'} /> },
            { key: 'current', header: 'Atual', render: (item) => item.is_current ? <StatusBadge value="active" /> : '-' },
            { key: 'issued', header: 'Emitida', render: (item) => formatOperationalDateTime(item.issued_at) },
            { key: 'expires', header: 'Expira', render: (item) => formatOperationalDateTime(item.expires_at) },
            { key: 'ip', header: 'IP', render: (item) => item.ip_address ?? '-' },
            {
              key: 'actions',
              header: 'Acoes',
              render: (item) => (
                <Button type="button" variant="danger" className="h-8 px-2" disabled={Boolean(item.revoked_at)} onClick={() => revokeMutation.mutate(item.id)}>
                  <Ban className="h-4 w-4" aria-hidden="true" />
                  Revogar
                </Button>
              ),
            },
          ]}
        />
      </div>
    </>
  );
}
