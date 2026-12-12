import type { RouteRecordRaw } from 'vue-router';

// Beheer > Livegang-controle: read only.
export const routes: RouteRecordRaw[] = [
  {
    path: 'beheer/livegang',
    name: 'go-live',
    component: () => import('./GoLiveView.vue'),
    meta: { permission: 'systeem', title: 'Livegang-controle' },
  },
];
