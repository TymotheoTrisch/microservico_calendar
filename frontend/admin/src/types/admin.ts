export type AdminDashboard = {
  status: 'operational' | 'attention' | string;
  metrics: {
    events_monitored: number;
    jobs_pending: number;
    jobs_failed: number;
    graph_accounts: number;
    last_sync_at: string | null;
  };
};

export type AdminHealthCheck = {
  name: string;
  status: string;
  details: Record<string, unknown>;
};

export type AdminHealth = {
  status: string;
  environment: string;
  version: string;
  server_time: string;
  checks: AdminHealthCheck[];
};
