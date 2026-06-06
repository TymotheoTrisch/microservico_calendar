import { Navigate, Route, Routes } from 'react-router-dom';
import { AuthLayout } from '../layouts/AuthLayout';
import { AdminLayout } from '../layouts/AdminLayout';
import { ProtectedRoute } from './ProtectedRoute';
import { AuditLogsPage } from '../pages/AuditLogsPage';
import { ChangePasswordPage } from '../pages/ChangePasswordPage';
import { ConsumersPage } from '../pages/ConsumersPage';
import { DashboardPage } from '../pages/DashboardPage';
import { EntraConfigurationPage } from '../pages/EntraConfigurationPage';
import { EventDetailsPage } from '../pages/EventDetailsPage';
import { EventsPage } from '../pages/EventsPage';
import { GraphAccountsPage } from '../pages/GraphAccountsPage';
import { HealthPage } from '../pages/HealthPage';
import { IntegrationErrorsPage } from '../pages/IntegrationErrorsPage';
import { JobDetailsPage } from '../pages/JobDetailsPage';
import { JobsPage } from '../pages/JobsPage';
import { LoginPage } from '../pages/LoginPage';
import { NotFoundPage } from '../pages/NotFoundPage';
import { OrganizationPage } from '../pages/OrganizationPage';
import { ReconciliationDetailsPage } from '../pages/ReconciliationDetailsPage';
import { ReconciliationPage } from '../pages/ReconciliationPage';
import { SecurityRolesPage } from '../pages/SecurityRolesPage';
import { SecuritySessionsPage } from '../pages/SecuritySessionsPage';
import { SecurityUsersPage } from '../pages/SecurityUsersPage';
import { SecurityJwtInspectPage } from '../pages/SecurityJwtInspectPage';
import { OperationalUserTokenTestPage } from '../pages/OperationalUserTokenTestPage';
import { SyncStatusPage } from '../pages/SyncStatusPage';

export function AdminRoutes() {
  return (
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
        <Route path="dashboard" element={<DashboardPage />} />
        <Route path="health" element={<HealthPage />} />
        <Route path="events" element={<EventsPage />} />
        <Route path="events/:id" element={<EventDetailsPage />} />
        <Route path="sync-status" element={<SyncStatusPage />} />
        <Route path="graph/accounts" element={<GraphAccountsPage />} />
        <Route path="jobs" element={<JobsPage />} />
        <Route path="jobs/:id" element={<JobDetailsPage />} />
        <Route path="reconciliation" element={<ReconciliationPage />} />
        <Route path="reconciliation/:id" element={<ReconciliationDetailsPage />} />
        <Route path="integration-errors" element={<IntegrationErrorsPage />} />
        <Route path="audit-logs" element={<AuditLogsPage />} />
        <Route path="consumers" element={<ConsumersPage />} />
        <Route path="organization" element={<OrganizationPage />} />
        <Route path="entra" element={<EntraConfigurationPage />} />
        <Route path="security/users" element={<SecurityUsersPage />} />
        <Route path="security/roles" element={<SecurityRolesPage />} />
        <Route path="security/sessions" element={<SecuritySessionsPage />} />
        <Route path="security/jwt" element={<SecurityJwtInspectPage />} />
        <Route path="security/operational-token-test" element={<OperationalUserTokenTestPage />} />
      </Route>

      <Route path="/" element={<Navigate to="/admin/dashboard" replace />} />
      <Route path="*" element={<NotFoundPage />} />
    </Routes>
  );
}
