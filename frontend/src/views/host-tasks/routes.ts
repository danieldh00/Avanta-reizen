import type { RouteRecordRaw } from 'vue-router';

// Beheer > Servertaken.
export const routes: RouteRecordRaw[] = [
  {
    path: 'beheer/servertaken',
    name: 'host-tasks',
    component: () => import('./HostTasksView.vue'),
    meta: { permission: 'systeem', title: 'Servertaken' },
  },
];
