import type { RouteRecordRaw } from 'vue-router';

// Auditlog under the CRM shell: read-only, same right as user management (as in the old CRM).
export const routes: RouteRecordRaw[] = [
  {
    path: 'auditlog',
    name: 'audit',
    component: () => import('./AuditLogView.vue'),
    meta: { permission: 'gebruikers', title: 'Auditlog' },
  },
];
