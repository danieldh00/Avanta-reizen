import type { RouteRecordRaw } from 'vue-router';

// Beheer > Wachtrij: waiting and failed background jobs; /app/beheer/wachtrij/<id> opens a failed job.
export const routes: RouteRecordRaw[] = [
  {
    path: 'beheer/wachtrij/:id?',
    name: 'queue',
    component: () => import('./QueueView.vue'),
    meta: { permission: 'systeem', title: 'Wachtrij' },
  },
];
