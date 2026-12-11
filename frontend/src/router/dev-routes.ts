import type { RouteRecordRaw } from 'vue-router';

/**
 * Routes that only exist in development (`vite dev`), such as the component showcase. Never in the production build.
 */
export const devRoutes: RouteRecordRaw[] = [
  {
    path: '/componenten',
    name: 'componenten',
    component: () => import('@/views/dev/ComponentShowcase.vue'),
    meta: { public: true },
  },
];
