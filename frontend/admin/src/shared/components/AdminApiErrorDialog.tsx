import { AlertTriangle, Clipboard } from 'lucide-react';
import { AdminApiException } from '../../api/apiErrors';
import { Dialog } from './Dialog';
import { Button } from './ui/Button';

type AdminApiErrorDialogProps = {
  error: unknown;
  onClose: () => void;
};

export function AdminApiErrorDialog({ error, onClose }: AdminApiErrorDialogProps) {
  const info = describeAdminError(error);
  const supportPayload = JSON.stringify(info.support, null, 2);

  async function copySupportPayload() {
    await navigator.clipboard?.writeText(supportPayload);
  }

  return (
    <Dialog
      title="Erro da Admin API"
      description="Detalhes técnicos para análise de suporte interno."
      onClose={onClose}
      footer={(
        <>
          <Button type="button" variant="secondary" onClick={() => void copySupportPayload()}>
            <Clipboard className="h-4 w-4" />
            Copiar detalhes
          </Button>
          <Button type="button" onClick={onClose}>Fechar</Button>
        </>
      )}
    >
      <div className="space-y-4">
        <div className="flex gap-3 rounded-md border border-red-200 bg-red-50 px-3 py-3 text-sm text-red-800">
          <AlertTriangle className="mt-0.5 h-5 w-5 shrink-0" />
          <div className="min-w-0">
            <p className="font-semibold">{info.message}</p>
            <p className="mt-1 text-red-700">Use o request ID e o codigo abaixo para cruzar com logs do backend.</p>
          </div>
        </div>

        <dl className="grid gap-3 text-sm sm:grid-cols-2">
          <Detail label="Status HTTP" value={info.status} />
          <Detail label="Codigo" value={info.code} />
          <Detail label="Request ID" value={info.requestId} mono />
          <Detail label="Tipo" value={info.kind} />
        </dl>

        {Object.keys(info.details).length > 0 ? (
          <div>
            <h3 className="mb-2 text-sm font-semibold text-ink">Detalhes</h3>
            <pre className="max-h-72 overflow-auto rounded-md border border-border bg-slate-950 p-3 text-xs text-slate-50">{JSON.stringify(info.details, null, 2)}</pre>
          </div>
        ) : null}
      </div>
    </Dialog>
  );
}

function Detail({ label, value, mono = false }: { label: string; value?: string | number | null; mono?: boolean }) {
  return (
    <div className="rounded-md border border-border bg-white px-3 py-2">
      <dt className="text-xs font-medium text-slate-500">{label}</dt>
      <dd className={mono ? 'mt-1 break-all font-mono text-xs text-ink' : 'mt-1 break-words text-sm text-ink'}>{value ?? '-'}</dd>
    </div>
  );
}

function describeAdminError(error: unknown) {
  if (error instanceof AdminApiException) {
    return {
      kind: 'admin_api',
      message: error.message,
      code: error.code,
      requestId: error.requestId,
      status: error.status,
      details: error.details,
      support: {
        kind: 'admin_api',
        message: error.message,
        code: error.code,
        request_id: error.requestId,
        status: error.status,
        details: error.details,
      },
    };
  }

  if (error instanceof Error) {
    return {
      kind: 'frontend',
      message: error.message,
      code: 'frontend.error',
      requestId: undefined,
      status: undefined,
      details: {},
      support: {
        kind: 'frontend',
        message: error.message,
      },
    };
  }

  return {
    kind: 'unknown',
    message: 'Erro inesperado no painel administrativo.',
    code: 'frontend.unknown_error',
    requestId: undefined,
    status: undefined,
    details: {},
    support: {
      kind: 'unknown',
      message: String(error),
    },
  };
}
