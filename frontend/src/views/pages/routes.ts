import type { RouteRecordRaw } from 'vue-router';

// Pagina's: the list of pages on the left, an open page (or "nieuw") in the side panel.
export const routes: RouteRecordRaw[] = [
  {
    path: 'paginas/:id?',
    name: 'pages',
    component: () => import('./PagesView.vue'),
    meta: { permission: 'content', title: "Pagina's" },
  },
];
