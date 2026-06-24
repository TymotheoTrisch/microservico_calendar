import { lazy, Suspense, useEffect, type ComponentType } from 'react';
import { Navigate, Route, Routes } from 'react-router-dom';
import { useAuth } from '../auth/useAuth';
import { AuthLayout } from '../layouts/AuthLayout';
import { AdminLayout } from '../layouts/AdminLayout';
import { ProtectedRoute } from './ProtectedRoute';
import { LoadingState } from '../shared/components/States';
import type { AdminPermission } from '../types/auth';

type LazyPage = ReturnType<typeof lazy> & {
  preload: () => Promise<{ default: ComponentType }>;
};

function lazyPage(loader: () => Promise<{ default: ComponentType }>): LazyPage {
  const component = lazy(loader) as LazyPage;
  component.preload = loader;

  return component;
}

const AuditLogsPage = lazyPage(() => import('../pages/AuditLogsPage').then((module) => ({ default: module.AuditLogsPage })));
const ChangePasswordPage = lazyPage(() => import('../pages/ChangePasswordPage').then((module) => ({ default: module.ChangePasswordPage })));
const ConsumersPage = lazyPage(() => import('../pages/ConsumersPage').then((module) => ({ default: module.ConsumersPage })));
const DashboardPage = lazyPage(() => import('../pages/DashboardPage').then((module) => ({ default: module.DashboardPage })));
const EntraConfigurationPage = lazyPage(() => import('../pages/EntraConfigurationPage').then((module) => ({ default: module.EntraConfigurationPage })));
const EventDetailsPage = lazyPage(() => import('../pages/EventDetailsPage').then((module) => ({ default: module.EventDetailsPage })));
const EventsPage = lazyPage(() => import('../pages/EventsPage').then((module) => ({ default: module.EventsPage })));
const GraphAccountsPage = lazyPage(() => import('../pages/GraphAccountsPage').then((module) => ({ default: module.GraphAccountsPage })));
const HealthPage = lazyPage(() => import('../pages/HealthPage').then((module) => ({ default: module.HealthPage })));
const IntegrationErrorsPage = lazyPage(() => import('../pages/IntegrationErrorsPage').then((module) => ({ default: module.IntegrationErrorsPage })));
const JobDetailsPage = lazyPage(() => import('../pages/JobDetailsPage').then((module) => ({ default: module.JobDetailsPage })));
const JobsPage = lazyPage(() => import('../pages/JobsPage').then((module) => ({ default: module.JobsPage })));
const LoginPage = lazyPage(() => import('../pages/LoginPage').then((module) => ({ default: module.LoginPage })));
const NotFoundPage = lazyPage(() => import('../pages/NotFoundPage').then((module) => ({ default: module.NotFoundPage })));
const OperationalUserTokenTestPage = lazyPage(() => import('../pages/OperationalUserTokenTestPage').then((module) => ({ default: module.OperationalUserTokenTestPage })));
const OrganizationPage = lazyPage(() => import('../pages/OrganizationPage').then((module) => ({ default: module.OrganizationPage })));
const ReconciliationDetailsPage = lazyPage(() => import('../pages/ReconciliationDetailsPage').then((module) => ({ default: module.ReconciliationDetailsPage })));
const ReconciliationPage = lazyPage(() => import('../pages/ReconciliationPage').then((module) => ({ default: module.ReconciliationPage })));
const SecurityJwtInspectPage = lazyPage(() => import('../pages/SecurityJwtInspectPage').then((module) => ({ default: module.SecurityJwtInspectPage })));
const SecurityRolesPage = lazyPage(() => import('../pages/SecurityRolesPage').then((module) => ({ default: module.SecurityRolesPage })));
const SecuritySessionsPage = lazyPage(() => import('../pages/SecuritySessionsPage').then((module) => ({ default: module.SecuritySessionsPage })));
const SyncStatusPage = lazyPage(() => import('../pages/SyncStatusPage').then((module) => ({ default: module.SyncStatusPage })));

const adminPages = [
  DashboardPage,
  EventsPage,
  EventDetailsPage,
  GraphAccountsPage,
  OrganizationPage,
  SyncStatusPage,
  JobsPage,
  JobDetailsPage,
  ReconciliationPage,
  ReconciliationDetailsPage,
  IntegrationErrorsPage,
  AuditLogsPage,
  ConsumersPage,
  EntraConfigurationPage,
  SecurityRolesPage,
  SecuritySessionsPage,
  SecurityJwtInspectPage,
  OperationalUserTokenTestPage,
];

export function AdminRoutes() {
  const auth = useAuth();

  useEffect(() => {
    if (!auth.isAuthenticated) return undefined;

    const preload = () => {
      void Promise.allSettled(adminPages.map((page) => page.preload()));
    };
    const windowWithIdle = window as Window & {
      requestIdleCallback?: (callback: () => void, options?: { timeout?: number }) => number;
      cancelIdleCallback?: (handle: number) => void;
    };

    if (windowWithIdle.requestIdleCallback) {
      const handle = windowWithIdle.requestIdleCallback(preload, { timeout: 1500 });

      return () => windowWithIdle.cancelIdleCallback?.(handle);
    }

    const timeout = window.setTimeout(preload, 500);

    return () => window.clearTimeout(timeout);
  }, [auth.isAuthenticated]);

  return (
    <Suspense fallback={<LoadingState label="Carregando modulo..." />}>
      <Routes>
        <Route element={<AuthLayout />}>
          <Route path="/login" element={<LoginPage />} />
          <Route path="/admin/login" element={<LoginPage />} />
        </Route>

        <Route
          path="/admin/change-password"
          element={
            <ProtectedRoute>
              <AuthLayout />
            </ProtectedRoute>
          }
        >
          <Route index element={<ChangePasswordPage />} />
        </Route>

        <Route
          path="/admin"
          element={
            <ProtectedRoute>
              <AdminLayout />
            </ProtectedRoute>
          }
        >
          <Route index element={<Navigate to="/admin/dashboard" replace />} />
          <Route path="dashboard" element={withPermission(<DashboardPage />, 'admin.dashboard.read')} />
          <Route path="health" element={withPermission(<HealthPage />, 'admin.health.read')} />
          <Route path="events" element={withPermission(<EventsPage />, 'admin.events.read')} />
          <Route path="events/:id" element={withPermission(<EventDetailsPage />, 'admin.events.read')} />
          <Route path="sync-status" element={withPermission(<SyncStatusPage />, 'admin.sync.read')} />
          <Route path="graph/accounts" element={withPermission(<GraphAccountsPage />, 'admin.graph.read')} />
          <Route path="jobs" element={withPermission(<JobsPage />, 'admin.jobs.read')} />
          <Route path="jobs/:id" element={withPermission(<JobDetailsPage />, 'admin.jobs.read')} />
          <Route path="reconciliation" element={withPermission(<ReconciliationPage />, 'admin.reconciliation.read')} />
          <Route path="reconciliation/:id" element={withPermission(<ReconciliationDetailsPage />, 'admin.reconciliation.read')} />
          <Route path="integration-errors" element={withPermission(<IntegrationErrorsPage />, 'admin.audit.read')} />
          <Route path="audit-logs" element={withPermission(<AuditLogsPage />, 'admin.audit.read')} />
          <Route path="consumers" element={withPermission(<ConsumersPage />, 'admin.consumers.manage')} />
          <Route path="organization" element={withPermission(<OrganizationPage />, 'admin.sync.read')} />
          <Route path="entra" element={withPermission(<EntraConfigurationPage />, 'admin.health.read')} />
          <Route path="security/roles" element={withPermission(<SecurityRolesPage />, 'admin.security.read')} />
          <Route path="security/sessions" element={withPermission(<SecuritySessionsPage />, 'admin.security.read')} />
          <Route path="security/jwt" element={withPermission(<SecurityJwtInspectPage />, 'admin.security.read')} />
          <Route path="security/operational-token-test" element={withPermission(<OperationalUserTokenTestPage />, 'admin.tokens.manage')} />
        </Route>

        <Route path="/" element={<Navigate to="/admin/dashboard" replace />} />
        <Route path="*" element={<NotFoundPage />} />
      </Routes>
    </Suspense>
  );
}

function withPermission(element: JSX.Element, permission: AdminPermission): JSX.Element {
  return <ProtectedRoute permission={permission}>{element}</ProtectedRoute>;
}
