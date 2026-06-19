export const providerOptions = [
  ['microsoft_graph', 'Microsoft Graph'],
  ['local', 'Plataforma local'],
] as const;

export const operationOptions = [
  ['sync_full_account', 'Sincronização completa'],
  ['sync_incremental_account', 'Sincronização incremental'],
  ['sync_range_account', 'Sincronização por intervalo'],
  ['graph_calendar_global_create', 'Publicação de evento'],
  ['graph_calendar_global_update', 'Atualização de evento'],
  ['graph_calendar_global_delete', 'Exclusão de evento'],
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
