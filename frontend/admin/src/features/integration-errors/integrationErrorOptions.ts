export const providerOptions = [
  ['microsoft_graph', 'Microsoft Graph'],
  ['local', 'Plataforma local'],
] as const;

export const operationOptions = [
  ['sync_full_account', 'Sincronização completa'],
  ['sync_incremental_account', 'Sincronização incremental'],
  ['sync_range_account', 'Sincronização por intervalo'],
  ['graph_event_create', 'Publicação de evento'],
  ['graph_event_update', 'Atualização de evento'],
  ['graph_event_delete', 'Exclusão de evento'],
] as const;

export const entityOptions = [
  ['calendar_event', 'Evento'],
  ['calendar_account', 'Conta Outlook'],
  ['sync_job', 'Job'],
  ['api_consumer', 'Consumer'],
  ['api_consumer_credential', 'Credencial de consumer'],
  ['admin_user', 'Administrador'],
  ['integration_error', 'Erro de integração'],
] as const;
