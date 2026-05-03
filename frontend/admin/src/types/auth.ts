export type AdminPermission =
  | 'admin.dashboard.read'
  | 'admin.health.read'
  | 'admin.events.read'
  | 'admin.events.inspect'
  | 'admin.graph.read'
  | 'admin.jobs.read'
  | 'admin.jobs.retry'
  | 'admin.audit.read'
  | 'admin.sync.read'
  | 'admin.sync.execute'
  | 'admin.tokens.manage'
  | 'admin.consumers.manage';

export type AdminUser = {
  id: string;
  email: string;
  name: string;
  roles: string[];
  permissions: AdminPermission[];
};

export type AdminLoginInput = {
  email: string;
  password: string;
};

export type AuthSession = {
  token: string;
  expiresAt: string;
  user: AdminUser;
};

export type AuthContextValue = {
  session: AuthSession | null;
  user: AdminUser | null;
  isAuthenticated: boolean;
  login: (input: AdminLoginInput) => Promise<void>;
  logout: () => Promise<void>;
};
