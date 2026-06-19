import { adminAuditApi } from './admin/adminAuditApi';
import { adminAuthApi } from './admin/adminAuthApi';
import { adminCalendarAccountsApi } from './admin/adminCalendarAccountsApi';
import { adminConsumersApi } from './admin/adminConsumersApi';
import { adminDashboardApi } from './admin/adminDashboardApi';
import { adminEventsApi } from './admin/adminEventsApi';
import { adminIntegrationErrorsApi } from './admin/adminIntegrationErrorsApi';
import { adminJobsApi } from './admin/adminJobsApi';
import { adminOrganizationApi } from './admin/adminOrganizationApi';
import { adminReconciliationApi } from './admin/adminReconciliationApi';
import { adminSecurityApi } from './admin/adminSecurityApi';
import { adminSyncStatusApi } from './admin/adminSyncStatusApi';

export const adminApi = {
  ...adminAuthApi,
  ...adminDashboardApi,
  ...adminEventsApi,
  ...adminSyncStatusApi,
  ...adminCalendarAccountsApi,
  ...adminJobsApi,
  ...adminIntegrationErrorsApi,
  ...adminAuditApi,
  ...adminConsumersApi,
  ...adminOrganizationApi,
  ...adminSecurityApi,
  ...adminReconciliationApi,
};
