import { FormEvent, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { KeyRound, Pencil, Power, RotateCcw, UserPlus } from 'lucide-react';
import { adminApi } from '../api/adminApi';
import { DataTable } from '../shared/components/DataTable';
import { PageHeader } from '../shared/components/PageHeader';
import { StatusBadge } from '../shared/components/StatusBadge';
import { ErrorState, LoadingState } from '../shared/components/States';
import { Button } from '../shared/components/ui/Button';
import { Card } from '../shared/components/ui/Card';
import { formatOperationalDateTime } from '../shared/formatters/dateTime';
import { hasPermission } from '../auth/permissions';
import { useAuth } from '../auth/useAuth';
import type { AdminSecurityUser } from '../types/admin';

export function SecurityUsersPage() {
  const queryClient = useQueryClient();
  const { user } = useAuth();
  const canManageRoles = hasPermission(user?.permissions, 'admin.roles.manage');
  const [email, setEmail] = useState('');
  const [status, setStatus] = useState('');
  const [role, setRole] = useState('');
  const [selected, setSelected] = useState<AdminSecurityUser | null>(null);
  const usersQuery = useQuery({
    queryKey: ['admin-security-users', email, status, role],
    queryFn: () => adminApi.securityUsers({ email, status, role, per_page: 50 }),
  });
  const rolesQuery = useQuery({ queryKey: ['admin-security-roles'], queryFn: adminApi.securityRoles, enabled: canManageRoles });
  const roles = rolesQuery.data ?? [];
  const roleNames = useMemo(() => roles.map((item) => item.name), [roles]);
  const invalidate = () => void queryClient.invalidateQueries({ queryKey: ['admin-security-users'] });
  const createMutation = useMutation({ mutationFn: adminApi.createSecurityUser, onSuccess: invalidate });
  const updateMutation = useMutation({
    mutationFn: ({ id, input }: { id: string; input: Record<string, unknown> }) => adminApi.updateSecurityUser(id, input),
    onSuccess: invalidate,
  });
  const resetMutation = useMutation({
    mutationFn: ({ id, password }: { id: string; password: string }) => adminApi.resetSecurityUserPassword(id, { password, must_change_password: true }),
    onSuccess: invalidate,
  });
  const statusMutation = useMutation({
    mutationFn: ({ id, enabled }: { id: string; enabled: boolean }) => adminApi.setSecurityUserEnabled(id, enabled),
    onSuccess: invalidate,
  });

  function handleCreate(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const input: Record<string, unknown> = {
      email: String(form.get('email') ?? ''),
      name: optionalFormValue(form, 'name'),
      password: optionalFormValue(form, 'password'),
      status: String(form.get('status') ?? 'active'),
      must_change_password: form.get('must_change_password') === 'on',
    };

    if (canManageRoles) {
      input.roles = [String(form.get('role') ?? 'operations_viewer')];
    }

    createMutation.mutate(input);
    event.currentTarget.reset();
  }

  function handleUpdate(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();

    if (!selected) {
      return;
    }

    const form = new FormData(event.currentTarget);
    const input: Record<string, unknown> = {
      name: String(form.get('name') ?? selected.name),
      status: String(form.get('status') ?? selected.status),
      must_change_password: form.get('must_change_password') === 'on',
    };

    if (canManageRoles) {
      input.roles = [String(form.get('role') ?? selected.roles[0] ?? 'operations_viewer')];
    }

    updateMutation.mutate({
      id: selected.id,
      input,
    });
  }

  return (
    <>
      <PageHeader title="Acesso local/bootstrap" description="Gerencie apenas identidades tecnicas locais usadas para bootstrap, emergencia e manutencao. Contas Outlook e permissoes funcionais ficam na tela Contas Outlook." />

      <div className="grid gap-4 xl:grid-cols-[1fr_360px]">
        <div className="space-y-4">
          <Card className="grid gap-3 md:grid-cols-4">
            <input className="h-10 rounded-md border border-border px-3 text-sm" placeholder="Filtrar por email" value={email} onChange={(event) => setEmail(event.target.value)} />
            <select className="h-10 rounded-md border border-border px-3 text-sm" value={status} onChange={(event) => setStatus(event.target.value)}>
              <option value="">Todos os status</option>
              <option value="active">Ativo</option>
              <option value="disabled">Desabilitado</option>
            </select>
            <select className="h-10 rounded-md border border-border px-3 text-sm" value={role} onChange={(event) => setRole(event.target.value)}>
              <option value="">Todas as roles</option>
              {roleNames.map((item) => <option key={item} value={item}>{item}</option>)}
            </select>
            <Button type="button" variant="secondary" onClick={() => { setEmail(''); setStatus(''); setRole(''); }}>
              <RotateCcw className="h-4 w-4" aria-hidden="true" />
              Limpar
            </Button>
          </Card>

          {usersQuery.isLoading ? <LoadingState label="Carregando usuarios..." /> : null}
          {usersQuery.isError ? <ErrorState message={usersQuery.error.message} /> : null}
          {createMutation.isError ? <ErrorState message={createMutation.error.message} /> : null}
          {updateMutation.isError ? <ErrorState message={updateMutation.error.message} /> : null}
          {resetMutation.isError ? <ErrorState message={resetMutation.error.message} /> : null}
          {statusMutation.isError ? <ErrorState message={statusMutation.error.message} /> : null}

          <DataTable
            items={usersQuery.data?.items ?? []}
            emptyMessage="Nenhum acesso local/bootstrap encontrado."
            columns={[
              { key: 'email', header: 'Acesso local', render: (item) => <div><p className="font-medium text-ink">{item.email}</p><p className="text-xs text-slate-500">{item.name}</p></div> },
              { key: 'status', header: 'Status', render: (item) => <StatusBadge value={item.status} /> },
              { key: 'roles', header: 'Roles', render: (item) => item.roles.join(', ') || '-' },
              { key: 'local', header: 'Senha local', render: (item) => item.has_local_password ? 'Configurada' : 'Nao configurada' },
              { key: 'last_login', header: 'Ultimo login', render: (item) => formatOperationalDateTime(item.last_login_at) },
              {
                key: 'actions',
                header: 'Acoes',
                render: (item) => (
                  <div className="flex flex-wrap gap-2">
                    <Button type="button" variant="secondary" className="h-8 px-2" onClick={() => setSelected(item)}>
                      <Pencil className="h-4 w-4" aria-hidden="true" />
                    </Button>
                    <Button type="button" variant={item.status === 'active' ? 'danger' : 'secondary'} className="h-8 px-2" onClick={() => statusMutation.mutate({ id: item.id, enabled: item.status !== 'active' })}>
                      <Power className="h-4 w-4" aria-hidden="true" />
                    </Button>
                    <Button type="button" variant="secondary" className="h-8 px-2" onClick={() => {
                      const password = window.prompt('Nova senha local do usuario');
                      if (password) resetMutation.mutate({ id: item.id, password });
                    }}>
                      <KeyRound className="h-4 w-4" aria-hidden="true" />
                    </Button>
                  </div>
                ),
              },
            ]}
          />
        </div>

        <div className="space-y-4">
          <Card>
            <h2 className="mb-3 text-sm font-semibold text-ink">Autorizar acesso</h2>
            <form className="space-y-3" onSubmit={handleCreate}>
              <input name="email" type="email" required className="h-10 w-full rounded-md border border-border px-3 text-sm" placeholder="email@empresa.com" />
              <input name="name" className="h-10 w-full rounded-md border border-border px-3 text-sm" placeholder="Nome opcional" />
              <input name="password" type="password" minLength={12} className="h-10 w-full rounded-md border border-border px-3 text-sm" placeholder="Senha local opcional" />
              {canManageRoles ? (
                <select name="role" className="h-10 w-full rounded-md border border-border px-3 text-sm" defaultValue="operations_viewer">
                  {roleNames.map((item) => <option key={item} value={item}>{item}</option>)}
                </select>
              ) : <p className="rounded-md border border-border bg-slate-50 px-3 py-2 text-xs text-slate-600">Sem admin.roles.manage: roles administrativas nao podem ser alteradas por esta sessao.</p>}
              <p className="rounded-md border border-border bg-slate-50 px-3 py-2 text-xs text-slate-600">Contas Outlook e perfis de calendario sao gerenciados somente em Contas Outlook.</p>
              <select name="status" className="h-10 w-full rounded-md border border-border px-3 text-sm" defaultValue="active">
                <option value="active">Ativo</option>
                <option value="disabled">Desabilitado</option>
              </select>
              <label className="flex items-center gap-2 text-sm text-slate-700">
                <input name="must_change_password" type="checkbox" />
                Exigir troca de senha
              </label>
              <Button type="submit" disabled={createMutation.isPending}>
                <UserPlus className="h-4 w-4" aria-hidden="true" />
                Autorizar
              </Button>
              <p className="text-xs text-slate-500">Isto cria apenas uma identidade tecnica local para bootstrap ou manutencao. Nao use esta tela para cadastrar usuarios Outlook.</p>
            </form>
          </Card>

          {selected ? (
            <Card>
              <h2 className="mb-3 text-sm font-semibold text-ink">Editar acesso local</h2>
              <form key={selected.id} className="space-y-3" onSubmit={handleUpdate}>
                <p className="text-sm text-slate-600">{selected.email}</p>
                <input name="name" defaultValue={selected.name} required className="h-10 w-full rounded-md border border-border px-3 text-sm" />
                {canManageRoles ? (
                  <select name="role" className="h-10 w-full rounded-md border border-border px-3 text-sm" defaultValue={selected.roles[0] ?? 'operations_viewer'}>
                    {roleNames.map((item) => <option key={item} value={item}>{item}</option>)}
                  </select>
                ) : <p className="rounded-md border border-border bg-slate-50 px-3 py-2 text-sm text-slate-600">Roles atuais: {selected.roles.join(', ') || '-'}</p>}
                <p className="rounded-md border border-border bg-slate-50 px-3 py-2 text-sm text-slate-600">Perfis de calendario sao gerenciados diretamente em Contas Outlook.</p>
                <p className="text-xs text-slate-500">Roles tecnicas controlam acesso local/bootstrap. Perfis funcionais de calendario pertencem as Contas Outlook.</p>
                <select name="status" className="h-10 w-full rounded-md border border-border px-3 text-sm" defaultValue={selected.status}>
                  <option value="active">Ativo</option>
                  <option value="disabled">Desabilitado</option>
                </select>
                <label className="flex items-center gap-2 text-sm text-slate-700">
                  <input name="must_change_password" type="checkbox" defaultChecked={selected.must_change_password} />
                  Exigir troca de senha
                </label>
                <Button type="submit" disabled={updateMutation.isPending}>Salvar</Button>
              </form>
            </Card>
          ) : null}
        </div>
      </div>
    </>
  );
}

function optionalFormValue(form: FormData, field: string): string | null {
  const value = String(form.get(field) ?? '').trim();

  return value === '' ? null : value;
}
