import { useState, type FormEvent } from 'react';
import type { AdminConsumer, AdminConsumerGrant } from '../../types/admin';
import {
  fieldHelp,
  operationDescriptions,
  operationOptions,
  scopeDescriptions,
  scopeOptions,
  type ConsumerFormInput,
} from './consumerConstants';
import { FieldLabel, FormSection, HelpTooltip, InputField, Notice, ToggleField } from './ConsumerFormControls';
import { GrantEditor } from './ConsumerGrantsEditor';

export function ConsumerForm({
  consumer,
  isCreate = false,
  onSubmit,
}: {
  consumer: AdminConsumer;
  isCreate?: boolean;
  onSubmit: (input: ConsumerFormInput) => void;
}) {
  const [enabled, setEnabled] = useState(consumer.enabled);
  const [allowAllAccounts, setAllowAllAccounts] = useState(consumer.allow_all_accounts);
  const [scopes, setScopes] = useState<string[]>(consumer.scopes);
  const [operations, setOperations] = useState<string[]>(consumer.operations);
  const [grants, setGrants] = useState<AdminConsumerGrant[]>(consumer.grants);
  const [consumerIdDraft, setConsumerIdDraft] = useState(consumer.consumer_id);
  const [entraAppIdDraft, setEntraAppIdDraft] = useState(consumer.entra_app_id || '');
  const [entraAppIdEdited, setEntraAppIdEdited] = useState(!isCreate && Boolean(consumer.entra_app_id));

  function updateConsumerId(value: string) {
    setConsumerIdDraft(value);
    if (isCreate && !entraAppIdEdited) {
      setEntraAppIdDraft(value.trim() ? `local:${value.trim()}` : '');
    }
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const consumerId = String(form.get('consumer_id') ?? '').trim();
    const entraAppId = String(form.get('entra_app_id') ?? '').trim();
    onSubmit({
      consumer_id: consumerId,
      display_name: String(form.get('display_name') ?? '').trim(),
      entra_app_id: entraAppId || (consumerId ? `local:${consumerId}` : ''),
      source_system: String(form.get('source_system') ?? '').trim(),
      enabled,
      allow_all_accounts: allowAllAccounts,
      description: String(form.get('description') ?? '').trim() || null,
      scopes,
      operations,
      grants,
    });
  }

  return (
    <form id="consumer-form" className="space-y-5" onSubmit={submit}>
      <FormSection title="Cadastro" description="Identidade persistida da integração confiável. O consumer ID não pode ser alterado após a criação.">
        <div className="grid gap-3 md:grid-cols-2">
          <InputField label={<FieldLabel label="Nome da identidade" help={fieldHelp.displayName} />} name="display_name" defaultValue={consumer.display_name} required />
          <InputField label={<FieldLabel label="Source system" help={fieldHelp.sourceSystem} />} name="source_system" defaultValue={consumer.source_system} required mono pattern="[a-z0-9][a-z0-9_.-]*" />
          <InputField
            label={<FieldLabel label="Consumer ID" help={fieldHelp.consumerId} />}
            name="consumer_id"
            value={consumerIdDraft}
            readOnly={!isCreate}
            required
            mono
            pattern="[a-z0-9][a-z0-9_.-]*"
            onChange={(event) => updateConsumerId(event.target.value)}
          />
          <InputField
            label={<FieldLabel label="Identificador Entra/local" help={fieldHelp.entraAppId} />}
            name="entra_app_id"
            value={entraAppIdDraft}
            mono
            placeholder={isCreate ? 'Gerado como local:<consumer_id>' : 'Identificador técnico'}
            onChange={(event) => {
              setEntraAppIdEdited(true);
              setEntraAppIdDraft(event.target.value);
            }}
          />
        </div>
        <label className="block">
          <span className="mb-1 block text-xs font-medium text-slate-600">Descrição</span>
          <textarea name="description" className="admin-input min-h-20 py-2" defaultValue={consumer.description ?? ''} />
        </label>
      </FormSection>

      <FormSection title={<FieldLabel label="Estado e alcance" help="Controla se o consumer pode operar e qual universo de contas ele alcança antes das ações específicas." />} description="O alcance define quais contas podem ser acessadas; scopes e operações definem o que pode ser feito.">
        <div className="grid gap-3 md:grid-cols-2">
          <ToggleField checked={enabled} onChange={setEnabled} title={<FieldLabel label="Consumer ativo" help={fieldHelp.enabled} />} description="Permite emissão e uso de sessões operacionais." />
          <ToggleField checked={allowAllAccounts} onChange={setAllowAllAccounts} title={<FieldLabel label="Permitir todas as contas" help={fieldHelp.allowAllAccounts} />} description="Quando ativo, grants de recurso não limitam o consumer." />
        </div>
        {allowAllAccounts ? <Notice tone="warning">Este consumer terá acesso a todas as contas autorizadas pelas demais políticas. Os grants abaixo serão preservados, mas não limitarão o alcance.</Notice> : null}
        {!allowAllAccounts && grants.length === 0 ? <Notice tone="danger">Consumer sem acesso a todas as contas e sem grants: nenhuma conta estará acessível.</Notice> : null}
      </FormSection>

      <div className="grid gap-5 xl:grid-cols-2">
        <PermissionSection title="Scopes" titleHelp={fieldHelp.scopes} description="Capacidades amplas declaradas na sessão." options={scopeOptions} descriptions={scopeDescriptions} selected={scopes} onChange={setScopes} />
        <PermissionSection title="Operações" titleHelp={fieldHelp.operations} description="Ações específicas permitidas pela autorização operacional." options={operationOptions} descriptions={operationDescriptions} selected={operations} onChange={setOperations} />
      </div>

      <FormSection
        title={<FieldLabel label="Grants de recurso" help={fieldHelp.grants} />}
        description={allowAllAccounts
          ? 'Preservados para quando o acesso global for desativado; enquanto ativo, não limitam o alcance.'
          : 'Restringem o alcance por conta, equipe, setor ou origem do evento quando o acesso global está desativado.'}
      >
        <GrantEditor grants={grants} onChange={setGrants} disabled={allowAllAccounts} />
      </FormSection>
    </form>
  );
}

function PermissionSection({
  title,
  titleHelp,
  description,
  options,
  descriptions,
  selected,
  onChange,
}: {
  title: string;
  titleHelp: string;
  description: string;
  options: string[];
  descriptions: Record<string, string>;
  selected: string[];
  onChange: (next: string[]) => void;
}) {
  const allOptions = Array.from(new Set([...options, ...selected])).sort();
  return (
    <FormSection title={<FieldLabel label={`${title} (${selected.length})`} help={titleHelp} />} description={description}>
      <div className="grid gap-2 sm:grid-cols-2">
        {allOptions.map((option) => (
          <label key={option} className="flex min-h-10 items-center gap-2 rounded-md border border-border bg-white px-3 py-2 text-sm text-ink">
            <input type="checkbox" checked={selected.includes(option)} onChange={(event) => onChange(event.target.checked ? [...selected, option].sort() : selected.filter((item) => item !== option))} />
            <span className="min-w-0 flex-1 break-all font-mono text-xs">{option}</span>
            <HelpTooltip text={descriptions[option] ?? 'Permissão customizada cadastrada para este consumer.'} />
          </label>
        ))}
      </div>
    </FormSection>
  );
}
