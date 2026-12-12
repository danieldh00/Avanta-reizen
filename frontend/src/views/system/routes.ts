import type { RouteRecordRaw } from 'vue-router';

// Beheer > Systeem (monitoring, incidents, software) and Beheer > Logboek (warnings and errors of the app).
export const routes: RouteRecordRaw[] = [
  {
    path: 'beheer/systeem',
    name: 'system',
    component: () => import('./SystemView.vue'),
    meta: { permission: 'systeem', title: 'Systeem' },
  },
  {
    path: 'beheer/logboek',
    name: 'log-book',
    component: () => import('./LogBookView.vue'),
    meta: { permission: 'systeem', title: 'Logboek' },
  },
];
