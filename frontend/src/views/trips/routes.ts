import type { RouteRecordRaw } from 'vue-router';

// Reistypes en landen: the list on the left, an open category (or "nieuw") in the side panel.
export const routes: RouteRecordRaw[] = [
  {
    path: 'reistypes-en-landen/:id?',
    name: 'trip-categories',
    component: () => import('./CategoriesView.vue'),
    meta: { permission: 'reizen', title: 'Reistypes en landen' },
  },
];
