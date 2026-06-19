import { useState, type FormEvent } from 'react';
import { Ban, Clipboard, Eye, EyeOff, Plus, X } from 'lucide-react';
import { Button } from '../../shared/components/ui/Button';
import { LoadingState } from '../../shared/components/States';
import { StatusBadge } from '../../shared/components/StatusBadge';
import type { AdminConsumer, AdminConsumerCredential } from '../../types/admin';
import { formatDate } from './consumerFormatters';
import { InputField } from './ConsumerFormControls';

export function CredentialsPanel({
  consumer,
  credentials,
  createdSecret,
  isCreating,
  isLoading,
  isRevoking,
  onCreate,
  onRevoke,
  onClearSecret,
}: {
  consumer: AdminConsumer;
  credentials: AdminConsumerCredential[];
  createdSecret: { credential_id: string; client_secret: string; warning: string } | null;
  isCreating: boolean;
  isLoading: boolean;
  isRevoking: boolean;
  onCreate: (input: { name?: string | null; expires_at?: string | null }) => void;
  onRevoke: (credentialId: string) => void;
  onClearSecret: () => void;
}) {
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const expiresAt = String(form.get('expires_at') ?? '').trim();

    onCreate({
      name: String(form.get('name') ?? '').trim() || null,
      expires_at: expiresAt ? new Date(expiresAt).toISOString() : null,
    });
    event.currentTarget.reset();
  }

  return (
    <div className="space-y-4">
      <form className="grid gap-2 rounded-md border border-border bg-slate-50/60 p-3 md:grid-cols-[minmax(0,1fr)_220px_auto]" onSubmit={submit}>
        <InputField label="Nome/uso" name="name" placeholder="Ex.: homologação, produção" />
        <InputField label="Expira em" name="expires_at" type="datetime-local" />
        <div className="flex items-end">
          <Button type="submit" disabled={isCreating || !consumer.enabled} className="h-10">
            <Plus className="h-4 w-4" />
            Criar chave
          </Button>
        </div>
      </form>

      {createdSecret ? <CreatedSecretNotice createdSecret={createdSecret} onClear={onClearSecret} /> : null}

      {isLoading ? <LoadingState label="Carregando credenciais..." /> : null}
      {!isLoading && credentials.length === 0 ? (
        <div className="rounded-md border border-dashed border-border px-4 py-6 text-center text-sm text-slate-500">Nenhuma credencial criada.</div>
      ) : null}
      {credentials.length > 0 ? (
        <div className="divide-y divide-border overflow-hidden rounded-md border border-border">
          {credentials.map((credential) => (
            <div key={credential.credential_id} className="grid gap-3 bg-white p-3 md:grid-cols-[minmax(0,1fr)_auto] md:items-center">
              <div className="min-w-0">
                <div className="flex flex-wrap items-center gap-2">
                  <p className="break-all font-mono text-xs font-semibold text-ink">{credential.credential_id}</p>
                  <StatusBadge value={credential.status} />
                </div>
                <p className="mt-1 text-xs text-slate-500">
                  hint {credential.secret_hint ?? '-'} · expira {credential.expires_at ? formatDate(credential.expires_at) : 'sem expiração'} · último uso {credential.last_used_at ? formatDate(credential.last_used_at) : 'nunca'}
                </p>
              </div>
              <Button
                type="button"
                variant="secondary"
                className="h-8 px-3"
                disabled={isRevoking || credential.status === 'revoked' || credential.revoked_at !== null}
                onClick={() => {
                  if (window.confirm(`Revogar credencial ${credential.credential_id}?`)) {
                    onRevoke(credential.credential_id);
                  }
                }}
              >
                <Ban className="h-4 w-4" />
                Revogar
              </Button>
            </div>
          ))}
        </div>
      ) : null}
    </div>
  );
}

function CreatedSecretNotice({
  createdSecret,
  onClear,
}: {
  createdSecret: { credential_id: string; client_secret: string; warning: string };
  onClear: () => void;
}) {
  const [revealed, setRevealed] = useState(false);
  const [copied, setCopied] = useState(false);
  const maskedSecret = '*'.repeat(Math.min(32, Math.max(12, createdSecret.client_secret.length)));

  async function copySecret() {
    try {
      await copyText(createdSecret.client_secret);
      setCopied(true);
      setRevealed(false);
      window.setTimeout(onClear, 1500);
    } catch {
      setCopied(false);
    }
  }

  return (
    <div className="rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
      <div className="flex items-start justify-between gap-3">
        <p className="font-semibold">{createdSecret.warning}</p>
        <Button type="button" variant="secondary" className="h-8 px-2" onClick={onClear} aria-label="Descartar segredo">
          <X className="h-4 w-4" />
        </Button>
      </div>
      <dl className="mt-2 grid gap-2">
        <div>
          <dt className="text-xs font-medium text-amber-800">credential_id</dt>
          <dd className="break-all font-mono text-xs">{createdSecret.credential_id}</dd>
        </div>
        <div>
          <dt className="text-xs font-medium text-amber-800">client_secret</dt>
          <dd className="break-all font-mono text-xs">{revealed ? createdSecret.client_secret : maskedSecret}</dd>
        </div>
      </dl>
      <div className="mt-3 flex flex-wrap gap-2">
        <Button type="button" className="h-8 px-3" onClick={() => void copySecret()}>
          <Clipboard className="h-4 w-4" />
          {copied ? 'Copiado' : 'Copiar e ocultar'}
        </Button>
        <Button type="button" variant="secondary" className="h-8 px-3" onClick={() => setRevealed((value) => !value)}>
          {revealed ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
          {revealed ? 'Ocultar' : 'Revelar'}
        </Button>
      </div>
    </div>
  );
}

async function copyText(value: string): Promise<void> {
  if (window.isSecureContext && navigator.clipboard?.writeText) {
    try {
      await navigator.clipboard.writeText(value);

      return;
    } catch {
      // Some local HTTP/IP contexts expose clipboard but reject writes.
    }
  }

  const textArea = document.createElement('textarea');
  textArea.value = value;
  textArea.setAttribute('readonly', '');
  textArea.style.position = 'fixed';
  textArea.style.opacity = '0';
  document.body.appendChild(textArea);
  textArea.focus();
  textArea.select();
  textArea.setSelectionRange(0, value.length);

  try {
    if (!document.execCommand('copy')) {
      throw new Error('Clipboard copy command was rejected.');
    }
  } finally {
    document.body.removeChild(textArea);
  }
}
