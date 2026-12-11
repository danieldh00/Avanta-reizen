import { createRouter, createWebHistory } from 'vue-router';

// Routes are private by default; a public route sets meta.public. The guard follows in phase 0.3.
export const router = createRouter({
  history: createWebHistory(),
  routes: [
    {
      path: '/',
      name: 'start',
      component: () => import('@/views/StartView.vue'),
      meta: { public: true },
    },
  ],
});
