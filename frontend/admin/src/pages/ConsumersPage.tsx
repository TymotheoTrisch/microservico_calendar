import { useEffect, useMemo, useState } from 'react';
import { Plus, RefreshCw } from 'lucide-react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { ConsumerFilters } from '../features/consumers/ConsumerFilters';
import { ConsumerForm } from '../features/consumers/ConsumerForm';
import { CredentialsPanel } from '../features/consumers/ConsumerCredentialsPanel';
import {
  DEFAULT_CONSUMER_FILTERS,
  EMPTY_CONSUMER,
  type ConsumerFormInput,
} from '../features/consumers/consumerConstants';
import {
  accessLabel,
  activeConsumerFilterCount,
  formatGrant,
  formatSource,
  updateConsumerFilters,
} from '../features/consumers/consumerFormatters';
import { ConsumersTable } from '../features/consumers/ConsumersTable';
import { DataListToolbar } from '../shared/components/DataListToolbar';
import { Dialog } from '../shared/components/Dialog';
import { ExportButtons } from '../shared/components/ExportButtons';
import { PageHeader } from '../shared/components/PageHeader';
import { ErrorState, LoadingState } from '../shared/components/States';
import { Button } from '../shared/components/ui/Button';
import { sourceSystemSelectOptions, useSourceSystemOptions } from '../shared/hooks/useSourceSystemOptions';
import type { AdminConsumer, AdminListFilters } from '../types/admin';

type CreatedSecret = {
  credential_id: string;
  client_secret: string;
  warning: string;
};

export function ConsumersPage() {
  const queryClient = useQueryClient();
  const [filters, setFilters] = useState<AdminListFilters>(DEFAULT_CONSUMER_FILTERS);
  const [filtersOpen, setFiltersOpen] = useState(false);
  const [editingId, setEditingId] = useState<string | null>(null);
  const [creating, setCreating] = useState(false);
  const [credentialsConsumerId, setCredentialsConsumerId] = useState<string | null>(null);
  const [createdSecret, setCreatedSecret] = useState<CreatedSecret | null>(null);

  useEffect(() => {
    if (!createdSecret) return undefined;

    const timeout = window.setTimeout(() => setCreatedSecret(null), 120000);

    return () => window.clearTimeout(timeout);
  }, [createdSecret]);

  const query = useQuery({
    queryKey: ['admin-consumers', filters],
    queryFn: () => adminApi.consumers(filters),
    staleTime: 15000,
  });
  const items = useMemo(() => query.data?.items ?? [], [query.data?.items]);
  const availableSourceOptions = useSourceSystemOptions();
  const sourceOptions = sourceSystemSelectOptions(availableSourceOptions, filters.source_system);
  const editing = useMemo(() => items.find((item) => item.id === editingId) ?? null, [editingId, items]);
  const credentialsConsumer = useMemo(() => items.find((item) => item.id === credentialsConsumerId) ?? null, [credentialsConsumerId, items]);
  const activeFiltersCount = activeConsumerFilterCount(filters, ['search', 'page', 'per_page']);

  const mutation = useMutation({
    mutationFn: ({ id, input }: { id: string; input: ConsumerFormInput }) => adminApi.updateConsumer(id, input),
    onSuccess: async () => {
      setEditingId(null);
      await queryClient.invalidateQueries({ queryKey: ['admin-consumers'] });
    },
  });
  const createMutation = useMutation({
    mutationFn: adminApi.createConsumer,
    onSuccess: async () => {
      setCreating(false);
      await queryClient.invalidateQueries({ queryKey: ['admin-consumers'] });
    },
  });
  const statusMutation = useMutation({
    mutationFn: ({ consumer, enabled }: { consumer: AdminConsumer; enabled: boolean }) => adminApi.updateConsumer(consumer.id, {
      ...consumerToInput(consumer),
      enabled,
    }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['admin-consumers'] });
    },
  });
  const credentialsQuery = useQuery({
    queryKey: ['admin-consumer-credentials', credentialsConsumerId],
    queryFn: () => adminApi.consumerCredentials(credentialsConsumerId ?? ''),
    enabled: credentialsConsumerId !== null,
  });
  const createCredentialMutation = useMutation({
    mutationFn: ({ consumerId, input }: { consumerId: string; input: Parameters<typeof adminApi.createConsumerCredential>[1] }) => adminApi.createConsumerCredential(consumerId, input),
    onSuccess: async (result) => {
      setCreatedSecret({
        credential_id: result.credential.credential_id,
        client_secret: result.client_secret,
        warning: result.warning,
      });
      await queryClient.invalidateQueries({ queryKey: ['admin-consumer-credentials', credentialsConsumerId] });
    },
  });
  const revokeCredentialMutation = useMutation({
    mutationFn: ({ consumerId, credentialId, reason }: { consumerId: string; credentialId: string; reason?: string }) => adminApi.revokeConsumerCredential(consumerId, credentialId, reason),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['admin-consumer-credentials', credentialsConsumerId] });
    },
  });

  function openCredentials(consumerId: string) {
    setCreatedSecret(null);
    setCredentialsConsumerId(consumerId);
  }

  function closeCredentials() {
    setCredentialsConsumerId(null);
    setCreatedSecret(null);
  }

  return (
    <>
      <PageHeader
        title="Consumers e grants"
        description="Governança das integrações confiáveis, permissões operacionais e alcance sobre contas."
        actions={(
          <Button type="button" onClick={() => setCreating(true)}>
            <Plus className="h-4 w-4" />
            Novo consumer
          </Button>
        )}
      />
      <div className="space-y-4">
        <DataListToolbar
          search={filters.search ?? ''}
          activeFiltersCount={activeFiltersCount}
          onSearchChange={(search) => updateConsumerFilters(setFilters, { search: search || undefined })}
          onClearSearch={() => updateConsumerFilters(setFilters, { search: undefined })}
          onOpenFilters={() => setFiltersOpen(true)}
          actions={(
            <>
              <Button type="button" variant="secondary" className="h-9 px-3" disabled={query.isFetching} onClick={() => void query.refetch()}>
                <RefreshCw className={query.isFetching ? 'h-4 w-4 animate-spin' : 'h-4 w-4'} />
                {query.isFetching ? 'Atualizando...' : 'Atualizar'}
              </Button>
              <ExportButtons
                items={items}
                fileName="consumers"
                columns={[
                  { key: 'consumer_id', header: 'Consumer', value: (item) => item.consumer_id },
                  { key: 'display_name', header: 'Identidade', value: (item) => item.display_name },
                  { key: 'source_system', header: 'Origem', value: (item) => formatSource(item.source_system) },
                  { key: 'enabled', header: 'Status', value: (item) => item.enabled ? 'Ativo' : 'Desabilitado' },
                  { key: 'access', header: 'Alcance', value: (item) => accessLabel(item) },
                  { key: 'scopes', header: 'Scopes', value: (item) => item.scopes.join(', ') },
                  { key: 'operations', header: 'Operações', value: (item) => item.operations.join(', ') },
                  { key: 'grants', header: 'Grants', value: (item) => item.grants.map(formatGrant).join(', ') },
                ]}
              />
            </>
          )}
        />

        {query.isLoading ? <LoadingState label="Carregando consumers..." /> : null}
        {query.isError ? <ErrorState message={query.error.message} /> : null}
        {mutation.isError ? <ErrorState message={mutation.error.message} /> : null}
        {createMutation.isError ? <ErrorState message={createMutation.error.message} /> : null}
        {statusMutation.isError ? <ErrorState message={statusMutation.error.message} /> : null}
        {createCredentialMutation.isError ? <ErrorState message={createCredentialMutation.error.message} /> : null}
        {revokeCredentialMutation.isError ? <ErrorState message={revokeCredentialMutation.error.message} /> : null}
        {mutation.isSuccess ? <div className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700">Consumer atualizado.</div> : null}
        {createMutation.isSuccess ? <div className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700">Consumer criado.</div> : null}

        {query.data ? (
          <ConsumersTable
            data={query.data}
            filters={filters}
            items={items}
            onEdit={setEditingId}
            onCredentials={openCredentials}
            onStatusChange={(consumer, enabled) => statusMutation.mutate({ consumer, enabled })}
            onPage={(page) => setFilters((current) => ({ ...current, page }))}
            onPerPage={(per_page) => setFilters((current) => ({ ...current, per_page, page: 1 }))}
            statusPending={statusMutation.isPending}
          />
        ) : null}
      </div>

      {editing ? (
        <ConsumerDialog
          consumer={editing}
          pending={mutation.isPending}
          submitLabel={mutation.isPending ? 'Salvando...' : 'Salvar alterações'}
          title={`Editar identidade ${editing.display_name}`}
          onClose={() => {
            mutation.reset();
            setEditingId(null);
          }}
          onSubmit={(input) => mutation.mutate({ id: editing.id, input })}
          error={mutation.error instanceof Error ? mutation.error.message : null}
        />
      ) : null}
      {creating ? (
        <ConsumerDialog
          consumer={EMPTY_CONSUMER}
          isCreate
          pending={createMutation.isPending}
          submitLabel={createMutation.isPending ? 'Criando...' : 'Criar consumer'}
          title="Novo consumer operacional"
          description="Cadastre uma integração externa com source_system, scopes, operações e grants."
          onClose={() => {
            createMutation.reset();
            setCreating(false);
          }}
          onSubmit={(input) => createMutation.mutate(input)}
          error={createMutation.error instanceof Error ? createMutation.error.message : null}
        />
      ) : null}
      {credentialsConsumer ? (
        <Dialog
          size="wide"
          title={`Credenciais de ${credentialsConsumer.display_name}`}
          description={<p className="pt-1 font-mono text-xs">Consumer: {credentialsConsumer.consumer_id}</p>}
          onClose={closeCredentials}
        >
          <CredentialsPanel
            consumer={credentialsConsumer}
            credentials={credentialsQuery.data ?? []}
            isLoading={credentialsQuery.isLoading}
            isCreating={createCredentialMutation.isPending}
            isRevoking={revokeCredentialMutation.isPending}
            createdSecret={createdSecret}
            onCreate={(input) => createCredentialMutation.mutate({ consumerId: credentialsConsumer.id, input })}
            onRevoke={(credentialId) => revokeCredentialMutation.mutate({ consumerId: credentialsConsumer.id, credentialId, reason: 'Revogada pelo painel admin.' })}
            onClearSecret={() => setCreatedSecret(null)}
          />
        </Dialog>
      ) : null}
      {filtersOpen ? (
        <ConsumerFilters
          filters={filters}
          sourceOptions={sourceOptions}
          onChange={setFilters}
          onClose={() => setFiltersOpen(false)}
          onClear={() => setFilters(DEFAULT_CONSUMER_FILTERS)}
        />
      ) : null}
    </>
  );
}

function consumerToInput(consumer: AdminConsumer): ConsumerFormInput {
  return {
    consumer_id: consumer.consumer_id,
    display_name: consumer.display_name,
    entra_app_id: consumer.entra_app_id,
    source_system: consumer.source_system,
    enabled: consumer.enabled,
    allow_all_accounts: consumer.allow_all_accounts,
    description: consumer.description ?? null,
    scopes: consumer.scopes,
    operations: consumer.operations,
    grants: consumer.grants,
  };
}

function ConsumerDialog({
  consumer,
  isCreate = false,
  pending,
  submitLabel,
  title,
  description,
  onClose,
  onSubmit,
  error,
}: {
  consumer: AdminConsumer;
  isCreate?: boolean;
  pending: boolean;
  submitLabel: string;
  title: string;
  description?: string;
  onClose: () => void;
  onSubmit: (input: ConsumerFormInput) => void;
  error?: string | null;
}) {
  return (
    <Dialog
      size="wide"
      title={title}
      description={description ?? <p className="pt-1 font-mono text-xs">Consumer: {consumer.consumer_id}</p>}
      onClose={onClose}
      footer={(
        <>
          <Button type="button" variant="secondary" onClick={onClose}>Cancelar</Button>
          <Button type="submit" form="consumer-form" disabled={pending}>{submitLabel}</Button>
        </>
      )}
    >
      {error ? <div className="mb-4"><ErrorState message={error} /></div> : null}
      <ConsumerForm key={isCreate ? 'new-consumer' : consumer.id} consumer={consumer} isCreate={isCreate} onSubmit={onSubmit} />
    </Dialog>
  );
}
