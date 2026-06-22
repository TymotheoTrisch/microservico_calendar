export type AdminPermission =
  | 'admin.dashboard.read'
  | 'admin.health.read'
  | 'admin.events.read'
  | 'admin.events.inspect'
  | 'admin.events.reprocess'
  | 'admin.events.rehydrate'
  | 'admin.events.repair'
  | 'admin.reconciliation.read'
  | 'admin.reconciliation.execute'
  | 'admin.reconciliation.ignore'
  | 'admin.graph.read'
  | 'admin.jobs.read'
  | 'admin.jobs.retry'
  | 'admin.audit.read'
  | 'admin.sync.read'
  | 'admin.sync.execute'
  | 'admin.tokens.manage'
  | 'admin.consumers.manage'
  | 'admin.roles.manage'
  | 'admin.calendar_access.manage'
  | 'admin.sessions.manage'
  | 'admin.security.read';

export type AdminUser = {
  id: string;
  email: string;
  name: string;
  roles: string[];
  permissions: AdminPermission[];
  mustChangePassword: boolean;
};

export type AdminLoginInput = {
  email: string;
  password: string;
};

export type AuthSession = {
  token?: string | null;
  expiresAt: string;
  user: AdminUser;
};

export type AuthContextValue = {
  session: AuthSession | null;
  user: AdminUser | null;
  isAuthenticated: boolean;
  isLoading: boolean;
  login: (input: AdminLoginInput) => Promise<void>;
  loginWithEntra: (accessToken: string) => Promise<void>;
  refresh: () => Promise<boolean>;
  changePassword: (input: AdminChangePasswordInput) => Promise<void>;
  logout: () => Promise<void>;
};

export type AdminChangePasswordInput = {
  current_password: string;
  new_password: string;
  new_password_confirmation: string;
};
