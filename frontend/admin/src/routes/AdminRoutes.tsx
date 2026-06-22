import { lazy, Suspense } from 'react';
import { Navigate, Route, Routes } from 'react-router-dom';
import { AuthLayout } from '../layouts/AuthLayout';
import { AdminLayout } from '../layouts/AdminLayout';
import { ProtectedRoute } from './ProtectedRoute';
import { LoadingState } from '../shared/components/States';
import type { AdminPermission } from '../types/auth';

const AuditLogsPage = lazy(() => import('../pages/AuditLogsPage').then((module) => ({ default: module.AuditLogsPage })));
const ChangePasswordPage = lazy(() => import('../pages/ChangePasswordPage').then((module) => ({ default: module.ChangePasswordPage })));
const ConsumersPage = lazy(() => import('../pages/ConsumersPage').then((module) => ({ default: module.ConsumersPage })));
const DashboardPage = lazy(() => import('../pages/DashboardPage').then((module) => ({ default: module.DashboardPage })));
const EntraConfigurationPage = lazy(() => import('../pages/EntraConfigurationPage').then((module) => ({ default: module.EntraConfigurationPage })));
const EventDetailsPage = lazy(() => import('../pages/EventDetailsPage').then((module) => ({ default: module.EventDetailsPage })));
const EventsPage = lazy(() => import('../pages/EventsPage').then((module) => ({ default: module.EventsPage })));
const GraphAccountsPage = lazy(() => import('../pages/GraphAccountsPage').then((module) => ({ default: module.GraphAccountsPage })));
const HealthPage = lazy(() => import('../pages/HealthPage').then((module) => ({ default: module.HealthPage })));
const IntegrationErrorsPage = lazy(() => import('../pages/IntegrationErrorsPage').then((module) => ({ default: module.IntegrationErrorsPage })));
const JobDetailsPage = lazy(() => import('../pages/JobDetailsPage').then((module) => ({ default: module.JobDetailsPage })));
const JobsPage = lazy(() => import('../pages/JobsPage').then((module) => ({ default: module.JobsPage })));
const LoginPage = lazy(() => import('../pages/LoginPage').then((module) => ({ default: module.LoginPage })));
const NotFoundPage = lazy(() => import('../pages/NotFoundPage').then((module) => ({ default: module.NotFoundPage })));
const OperationalUserTokenTestPage = lazy(() => import('../pages/OperationalUserTokenTestPage').then((module) => ({ default: module.OperationalUserTokenTestPage })));
const OrganizationPage = lazy(() => import('../pages/OrganizationPage').then((module) => ({ default: module.OrganizationPage })));
const ReconciliationDetailsPage = lazy(() => import('../pages/ReconciliationDetailsPage').then((module) => ({ default: module.ReconciliationDetailsPage })));
const ReconciliationPage = lazy(() => import('../pages/ReconciliationPage').then((module) => ({ default: module.ReconciliationPage })));
const SecurityJwtInspectPage = lazy(() => import('../pages/SecurityJwtInspectPage').then((module) => ({ default: module.SecurityJwtInspectPage })));
const SecurityRolesPage = lazy(() => import('../pages/SecurityRolesPage').then((module) => ({ default: module.SecurityRolesPage })));
const SecuritySessionsPage = lazy(() => import('../pages/SecuritySessionsPage').then((module) => ({ default: module.SecuritySessionsPage })));
const SyncStatusPage = lazy(() => import('../pages/SyncStatusPage').then((module) => ({ default: module.SyncStatusPage })));

export function AdminRoutes() {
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
