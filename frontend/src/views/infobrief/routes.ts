import type { RouteRecordRaw } from 'vue-router';

// Infobrief: the list and, next to it, the panel of one infobrief (/app/infobrief/<id> or /app/infobrief/nieuw).
export const routes: RouteRecordRaw[] = [
  {
    path: 'infobrief/:id?',
    name: 'infobrief',
    component: () => import('./InfobriefView.vue'),
    meta: { permission: 'infobrief', title: 'Infobrief' },
  },
];
