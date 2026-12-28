import type { RouteRecordRaw } from 'vue-router';

// Deelnemers: the list with the selected person in the side panel (/app/deelnemers/<id>).
export const routes: RouteRecordRaw[] = [
  {
    path: 'deelnemers/:id?',
    name: 'persons',
    component: () => import('./PersonsView.vue'),
    meta: { permission: 'deelnemers', everywhere: true, title: 'Deelnemers' },
  },
];
