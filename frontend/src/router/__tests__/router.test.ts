import { afterEach, describe, expect, it, vi } from 'vitest';
import { z } from 'zod';
import { api } from '@/api/http';
import { router } from '../index';

const ensureSession = vi.hoisted(() => vi.fn());
const clearSession = vi.hoisted(() => vi.fn());
vi.mock('@/session', () => ({ ensureSession, clearSession }));

describe('router', () => {
  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('opens public routes without a session check', async () => {
    await router.push('/inloggen');
    expect(router.currentRoute.value.name).toBe('login');
    expect(ensureSession).not.toHaveBeenCalled();
  });

  it('sends a visitor of a private route to the login screen', async () => {
    router.addRoute({ path: '/prive', name: 'private', component: { template: '<p/>' } });
    ensureSession.mockResolvedValueOnce(null);
    await router.push('/prive');
    expect(router.currentRoute.value.name).toBe('login');
    expect(router.currentRoute.value.query.terug).toBe('/prive');
  });

  it('clears the session and goes to login with the current page on a 401', async () => {
    await router.push('/');
    vi.stubGlobal('fetch', vi.fn<typeof fetch>().mockResolvedValue(new Response('{}', { status: 401 })));

    await expect(api.request('/api/x', { schema: z.unknown() })).rejects.toThrow();
    await vi.waitFor(() => {
      expect(router.currentRoute.value.name).toBe('login');
    });

    expect(clearSession).toHaveBeenCalled();
    expect(router.currentRoute.value.query.terug).toBe('/');
  });

  it('does not navigate again on a 401 while already on the login screen', async () => {
    await router.push('/inloggen');
    const push = vi.spyOn(router, 'push');
    vi.stubGlobal('fetch', vi.fn<typeof fetch>().mockResolvedValue(new Response('{}', { status: 401 })));

    await expect(api.request('/api/x', { schema: z.unknown() })).rejects.toThrow();
    expect(push).not.toHaveBeenCalled();
  });
});
