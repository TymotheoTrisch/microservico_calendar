export type SyncRecord = Record<string, unknown>;

export type SyncFilters = {
  search: string;
  provider: string;
  syncEnabled: string;
  syncState: string;
  checkpointStatus: string;
  teamCode: string;
  sectorCode: string;
};

export type SelectOption = {
  value: string;
  label: string;
};

export const initialSyncFilters: SyncFilters = {
  search: '',
  provider: '',
  syncEnabled: 'enabled',
  syncState: '',
  checkpointStatus: '',
  teamCode: '',
  sectorCode: '',
};
