import type { RouteRecordRaw } from 'vue-router';

// Betalingen: the overview with the payments of the selected booking in the side panel (/app/betalingen/<id>).
export const routes: RouteRecordRaw[] = [
  {
    path: 'betalingen/:id?',
    name: 'payments',
    component: () => import('./PaymentsView.vue'),
    meta: { permission: 'betalingen', title: 'Betalingen' },
  },
];
