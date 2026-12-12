import type { RouteRecordRaw } from 'vue-router';

// Reisleiders: the list on the left, an open guide (or "nieuw") in the side panel.
export const routes: RouteRecordRaw[] = [
  {
    path: 'reisleiders/:id?',
    name: 'guides',
    component: () => import('./GuidesView.vue'),
    meta: { permission: 'reizen', title: 'Reisleiders' },
  },
];
