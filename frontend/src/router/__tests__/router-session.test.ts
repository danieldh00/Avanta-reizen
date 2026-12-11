import { afterEach, describe, expect, it, vi } from 'vitest';
import { router } from '../index';

// Real session module and API client; only fetch is replaced. Guards against the 401 handler of the session check
// racing the guard's own redirect and losing the return path.
describe('router with the real session check', () => {
  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('sends a visitor of a private route to login with that route as return path', async () => {
    await router.push('/');
    router.addRoute({ path: '/reizen/:id', name: 'trip', component: { template: '<p/>' } });
    vi.stubGlobal('fetch', vi.fn<typeof fetch>().mockResolvedValue(new Response('{}', { status: 401 })));

    const push = vi.spyOn(router, 'push');

    await router.push('/reizen/x');

    // Only the test's own navigation: the 401 of the session check must not start a second one.
    expect(push).toHaveBeenCalledOnce();

    expect(router.currentRoute.value.name).toBe('login');
    expect(router.currentRoute.value.query.terug).toBe('/reizen/x');
  });
});
