import type { RouteRecordRaw } from 'vue-router';

// Search results (/app/zoeken?q=...): any logged-in user; the server decides which sources are searched.
export const routes: RouteRecordRaw[] = [
  { path: 'zoeken', name: 'search', component: () => import('./SearchView.vue'), meta: { title: 'Zoeken' } },
];
