import assert from 'node:assert/strict';
import { readdir, readFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { createServer } from 'vite';

const server = await createServer({
  configFile: fileURLToPath(new URL('../vite.config.ts', import.meta.url)),
  logLevel: 'error',
  server: { middlewareMode: true },
});

try {
  await testPermissions();
  await testAdminMenu();
  await testAdminPanelContracts();
  await testCalendarAccountAccess();
  await testAuthStorage();
  await testAdminSessionManager();
  await testTableSorting();
  console.log('Frontend tests: OK');
} finally {
  await server.close();
}

async function testTableSorting() {
  const { sortTableItems } = await server.ssrLoadModule('/src/shared/utils/tableSort.ts');
  const items = [{ name: 'Conta 10' }, { name: 'Conta 2' }, { name: 'Conta 1' }];

  assert.deepEqual(sortTableItems(items, (item) => item.name, 'asc').map((item) => item.name), ['Conta 1', 'Conta 2', 'Conta 10']);
  assert.deepEqual(sortTableItems(items, (item) => item.name, 'desc').map((item) => item.name), ['Conta 10', 'Conta 2', 'Conta 1']);
}

async function testPermissions() {
  const { hasPermission } = await server.ssrLoadModule('/src/auth/permissions.ts');

  assert.equal(hasPermission(undefined, 'admin.dashboard.read'), false);
  assert.equal(hasPermission([], 'admin.dashboard.read'), false);
  assert.equal(hasPermission(['admin.dashboard.read'], 'admin.dashboard.read'), true);
  assert.equal(hasPermission(['admin.dashboard.read'], 'admin.tokens.manage'), false);
}

async function testAdminMenu() {
  const { adminMenu, getVisibleAdminMenu } = await server.ssrLoadModule('/src/layouts/adminMenu.ts');

  assert.equal(adminMenu.length > 10, true);
  assert.deepEqual(
    getVisibleAdminMenu(['admin.dashboard.read', 'admin.security.read']).map((item) => item.to),
    [
      '/admin/dashboard',
      '/admin/security/roles',
      '/admin/security/sessions',
      '/admin/security/jwt',
    ],
  );
  assert.equal(getVisibleAdminMenu(['admin.security.read']).some((item) => item.to === '/admin/security/users'), false);
  assert.equal(getVisibleAdminMenu(['admin.security.read']).some((item) => item.to.includes('operational-token-test')), false);
  assert.equal(getVisibleAdminMenu(['admin.tokens.manage']).some((item) => item.to.includes('operational-token-test')), true);
}

async function testAdminPanelContracts() {
  const { adminMenu } = await server.ssrLoadModule('/src/layouts/adminMenu.ts');
  const routesSource = await readFile(fileURLToPath(new URL('../src/routes/AdminRoutes.tsx', import.meta.url)), 'utf8');
  const apiSource = await adminApiSource();
  const calendarAccountsSource = [
    await readFile(fileURLToPath(new URL('../src/pages/CalendarAccountsPage.tsx', import.meta.url)), 'utf8'),
    await readFile(fileURLToPath(new URL('../src/features/calendar-accounts/CalendarAccountsTable.tsx', import.meta.url)), 'utf8'),
  ].join('\n');
  const eventsPageSource = await readFile(fileURLToPath(new URL('../src/pages/EventsPage.tsx', import.meta.url)), 'utf8');
  const eventFiltersSource = await readFile(fileURLToPath(new URL('../src/features/events/EventFilters.tsx', import.meta.url)), 'utf8');
  const eventTableSource = await readFile(fileURLToPath(new URL('../src/features/events/EventTable.tsx', import.meta.url)), 'utf8');
  const dataTableSource = await readFile(fileURLToPath(new URL('../src/shared/components/DataTable.tsx', import.meta.url)), 'utf8');
  const dashboardSource = await readFile(fileURLToPath(new URL('../src/pages/DashboardPage.tsx', import.meta.url)), 'utf8');
  const adminLayoutSource = await readFile(fileURLToPath(new URL('../src/layouts/AdminLayout.tsx', import.meta.url)), 'utf8');

  const menuRoutes = adminMenu.map((item) => item.to);
  assert.equal(new Set(menuRoutes).size, menuRoutes.length, 'Admin menu routes must be unique.');
  assert.equal(adminMenu.some((item) => item.to === '/admin/security/users'), false, 'Acesso local must not be exposed in the admin menu.');
  assert.equal(routesSource.includes('security/users'), false, 'Acesso local routes must not be registered in AdminRoutes.');
  assert.equal(apiSource.includes('/security/users'), false, 'Acesso local API client methods must not be exposed.');
  assert.equal(apiSource.includes('admin.users.manage'), false, 'Inactive local user permission must not be used by the frontend API layer.');

  for (const item of adminMenu) {
    const routePath = item.to.replace(/^\/admin\/?/, '');
    assert.equal(routesSource.includes(`path="${routePath}"`), true, `${item.to} must be registered in AdminRoutes.`);
    assert.equal(routesSource.includes(`'${item.permission}'`), true, `${item.to} must be protected by ${item.permission}.`);
  }

  const requiredApiFragments = [
    "get('/dashboard'",
    "get('/health'",
    "get('/events'",
    "get('/sync-status'",
    "get('/calendar-accounts'",
    "get('/jobs'",
    "get('/integration-errors'",
    "get('/audit-logs'",
    "get('/consumers'",
    "get('/organization'",
    "get('/entra-configuration'",
    "get('/security/calendar-access-profiles'",
    "get('/security/sessions'",
    "post('/security/jwt/inspect'",
    "post('/auth/logout'",
    "post('/auth/refresh'",
  ];

  for (const fragment of requiredApiFragments) {
    assert.equal(apiSource.includes(fragment), true, `adminApi must keep ${fragment}.`);
  }

  assert.equal(calendarAccountsSource.includes('refetchInterval:'), false, 'Calendar accounts list must not use continuous polling.');
  assert.equal(calendarAccountsSource.includes("refetchOnWindowFocus: 'always'"), true, 'Calendar accounts list must refresh after returning to the panel.');
  assert.equal(calendarAccountsSource.includes('await query.refetch();'), true, 'Calendar account editing must start from a fresh list item.');
  assert.equal(calendarAccountsSource.includes('confirmSyncChange'), true, 'Calendar account sync enable/disable must require double confirmation.');
  assert.equal(calendarAccountsSource.includes('Reativar sync'), true, 'Calendar accounts must expose sync reactivation from the frontend.');
  assert.equal(eventsPageSource.includes('onSortChange='), true, 'Event table sorting must update the validated event query filters.');
  assert.equal(eventsPageSource.includes('function eventSortFromUrl'), true, 'Event sort query params must be validated before hitting the backend.');
  assert.equal(eventsPageSource.includes("queryKey: ['admin-events', filters]"), true, 'Event filters must be part of the backend query key.');
  assert.equal(eventsPageSource.includes('queryFn: () => adminApi.events(filters)'), true, 'Event filters and pagination must be applied by the backend.');
  assert.equal(eventsPageSource.includes('admin-events-dataset'), false, 'Event list must not load the whole event dataset into the browser.');
  assert.equal(eventFiltersSource.includes('DataListToolbar'), true, 'Event filters must use the shared list toolbar.');
  assert.equal(eventFiltersSource.includes('DataListFilterDialog'), true, 'Event filters must use the shared filter dialog.');
  assert.equal(eventTableSource.includes('sortKey:'), true, 'Event table must expose controlled sort keys.');
  assert.equal(dataTableSource.includes('onSortChange'), true, 'Shared table sorting must support controlled sorting when a page opts into remote sort.');
  assert.equal(dashboardSource.includes('WeekStrip'), false, 'Dashboard must not show decorative week data.');
  assert.equal(adminLayoutSource.includes('CalendarSidebarPanel'), false, 'Sidebar must not show a decorative calendar.');
}

async function adminApiSource() {
  const rootSource = await readFile(fileURLToPath(new URL('../src/api/adminApi.ts', import.meta.url)), 'utf8');
  const moduleDir = fileURLToPath(new URL('../src/api/admin/', import.meta.url));
  const moduleFiles = await readdir(moduleDir);
  const moduleSources = await Promise.all(
    moduleFiles
      .filter((file) => file.endsWith('.ts'))
      .map((file) => readFile(fileURLToPath(new URL(`../src/api/admin/${file}`, import.meta.url)), 'utf8')),
  );

  return [rootSource, ...moduleSources].join('\n');
}

async function testCalendarAccountAccess() {
  const {
    calendarAccessProfile,
    currentOperatorAccess,
    governanceEntries,
    isCalendarProfileCode,
    operatorAccessReason,
    sourceLabels,
  } = await server.ssrLoadModule('/src/features/calendarAccounts/accountAccess.ts');

  const account = {
    calendar_access_profile: { code: 'own_read_only', name: 'Propria conta' },
    admin_governance: {
      current_operator_access: { can_read: true, can_operate: false, reason: 'Acesso por equipe', source: 'team' },
      readers: [{ owner_email: 'reader@example.com', read_sources: ['team'] }],
      writers: [{ owner_email: 'writer@example.com', write_sources: ['platform_admin'] }],
    },
  };

  assert.deepEqual(calendarAccessProfile(account), { code: 'own_read_only', name: 'Propria conta' });
  assert.equal(currentOperatorAccess(account).can_read, true);
  assert.equal(operatorAccessReason(currentOperatorAccess(account)), 'Acesso por equipe');
  assert.equal(governanceEntries(account, 'readers')[0].owner_email, 'reader@example.com');
  assert.equal(sourceLabels(['own', 'unknown_source']), 'própria conta, unknown_source');
  assert.equal(isCalendarProfileCode('own_read_only'), true);
  assert.equal(isCalendarProfileCode('platform_admin'), false);
}

async function testAdminSessionManager() {
  const windowMock = createWindowMock();
  globalThis.window = windowMock;
  globalThis.localStorage = windowMock.localStorage;

  const { getAdminSession, refreshAdminSession, saveAdminSession } = await server.ssrLoadModule('/src/auth/adminSessionManager.ts');
  const session = testSession('initial-token');
  let refreshCalls = 0;

  saveAdminSession(session);

  const [first, second] = await Promise.all([
    refreshAdminSession(async () => {
      refreshCalls += 1;
      await new Promise((resolve) => setTimeout(resolve, 10));

      return testSession('refreshed-token');
    }),
    refreshAdminSession(async () => {
      refreshCalls += 1;

      return testSession('unexpected-token');
    }),
  ]);

  assert.equal(refreshCalls, 1);
  assert.equal(first?.token, 'refreshed-token');
  assert.equal(second?.token, 'refreshed-token');
  assert.equal(getAdminSession()?.token, 'refreshed-token');

  saveAdminSession(testSession(null));

  const cookieOnly = await refreshAdminSession(async () => {
    refreshCalls += 1;

    return testSession(null);
  });

  assert.equal(cookieOnly?.token, null);
  assert.equal(cookieOnly?.user.email, 'admin@example.com');
}

async function testAuthStorage() {
  const windowMock = createWindowMock();
  globalThis.window = windowMock;
  globalThis.localStorage = windowMock.localStorage;

  const { clearSession, getStoredSession, storeSession, subscribeToSessionChanges } = await server.ssrLoadModule('/src/auth/authStorage.ts');

  let changes = 0;
  const unsubscribe = subscribeToSessionChanges(() => {
    changes += 1;
  });

  const session = testSession('opaque-token');

  storeSession(session);
  assert.deepEqual(getStoredSession(), session);
  assert.equal(changes, 1);

  clearSession();
  assert.equal(getStoredSession(), null);
  assert.equal(changes, 2);

  windowMock.localStorage.setItem('calendar_admin_session', '{invalid-json');
  assert.equal(getStoredSession(), null);
  assert.equal(windowMock.localStorage.getItem('calendar_admin_session'), null);
  assert.equal(changes, 2);

  unsubscribe();
  storeSession(session);
  assert.equal(changes, 2);
}

function testSession(token = 'opaque-token') {
  return {
    token,
    expiresAt: '2026-06-07T18:00:00.000Z',
    user: {
      id: 'admin-1',
      email: 'admin@example.com',
      name: 'Admin',
      roles: ['platform_admin'],
      permissions: ['admin.dashboard.read'],
      mustChangePassword: false,
    },
  };
}

function createWindowMock() {
  const storage = new Map();
  const listeners = new Map();

  return {
    localStorage: {
      getItem: (key) => storage.get(key) ?? null,
      setItem: (key, value) => storage.set(key, String(value)),
      removeItem: (key) => storage.delete(key),
    },
    addEventListener: (event, listener) => {
      const eventListeners = listeners.get(event) ?? new Set();
      eventListeners.add(listener);
      listeners.set(event, eventListeners);
    },
    removeEventListener: (event, listener) => {
      listeners.get(event)?.delete(listener);
    },
    dispatchEvent: (event) => {
      listeners.get(event.type)?.forEach((listener) => listener(event));
      return true;
    },
  };
}
