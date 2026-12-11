import type { RouteRecordRaw } from 'vue-router';

// Fotobibliotheek: the photos as a grid, an open photo in the side panel (/app/fotobibliotheek/<id>).
export const routes: RouteRecordRaw[] = [
  {
    path: 'fotobibliotheek/:id?',
    name: 'media',
    component: () => import('./MediaView.vue'),
    meta: { permission: 'media', title: 'Fotobibliotheek' },
  },
];
