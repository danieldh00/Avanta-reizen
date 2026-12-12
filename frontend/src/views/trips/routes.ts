import type { RouteRecordRaw } from 'vue-router';

// Reizen and Reistypes en landen: the list on the left, an open item (or "nieuw") in the side panel.
export const routes: RouteRecordRaw[] = [
  {
    path: 'reizen/:id?',
    name: 'trips',
    component: () => import('./TripsView.vue'),
    meta: { permission: 'reizen', title: 'Reizen' },
  },
  {
    path: 'reistypes-en-landen/:id?',
    name: 'trip-categories',
    component: () => import('./CategoriesView.vue'),
    meta: { permission: 'reizen', title: 'Reistypes en landen' },
  },
];
