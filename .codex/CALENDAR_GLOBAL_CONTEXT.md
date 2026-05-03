# Calendar Global Context

## Estado atual de referencia

Calendar Global e o fluxo de eventos corporativos sincronizados com Microsoft Graph.

Identidade funcional:

- `source_system=calendar_global`.

Nao usar:

- `calendar_global_event` como contrato publico ou atalho funcional.

## Entidades relevantes

- `calendar_events`: evento local canonico.
- `calendar_event_read_models`: projecao de consulta.
- `calendar_accounts`: mailbox/conta dona.
- `event_links`: vinculo com Graph.
- `sync_jobs`: unidade operacional assincrona.

## Semanticas importantes

### Delete

Com link Graph ativo, delete deve criar job e manter evento diagnosticavel ate sucesso Graph. Soft delete local so deve ocorrer apos confirmacao do worker.

### Respond

Respond e permitido somente quando a mailbox dona e attendee. Organizer e unrelated devem ser bloqueados com mensagem clara.

### Forward

Forward e encaminhamento Outlook/Graph. Nao altera `attendees`, nao reprojeta participantes e nao substitui update do evento.

### Diagnostics

`publication_diagnostics` deve comunicar pending, failed e completed de forma acionavel para suporte e painel admin.

## Fronteiras

Mudancas em Calendar Global nao devem alterar comportamento Home Office, Blackout ou Holiday sem solicitacao explicita.
