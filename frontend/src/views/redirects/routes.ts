import type { RouteRecordRaw } from 'vue-router';

// Doorverwijzingen en het 404-logboek: de lijst links, een open doorverwijzing (of "nieuw") in het zijpaneel.
export const routes: RouteRecordRaw[] = [
  {
    path: 'doorverwijzingen/:id?',
    name: 'redirects',
    component: () => import('./RedirectsView.vue'),
    meta: { permission: 'content', title: 'Doorverwijzingen' },
  },
];
