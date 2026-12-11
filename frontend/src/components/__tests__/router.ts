import { createMemoryHistory, createRouter, type Router } from 'vue-router';

/** A small in-memory router for components that render RouterLink or read the route. */
export async function testRouter(path = '/reizen'): Promise<Router> {
  const empty = { template: '<div />' };
  const router = createRouter({
    history: createMemoryHistory(),
    routes: ['/', '/reizen', '/deelnemers', '/beheer', '/berichten'].map((routePath) => ({
      path: routePath,
      component: empty,
    })),
  });
  await router.push(path);
  await router.isReady();
  return router;
}
