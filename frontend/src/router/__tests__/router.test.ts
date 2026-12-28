import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { z } from 'zod';
import { ApiError } from '@/api/errors';
import { api } from '@/api/http';
import { activeToasts } from '@/components/toast';
import { answerLogin, askLogin, loginQuestion, resetLogin } from '@/relogin';
import { failedNavigation } from '../navigation-failure';
import { router } from '../index';

const ensureSession = vi.hoisted(() => vi.fn());
const clearSession = vi.hoisted(() => vi.fn());
vi.mock('@/session', () => ({ ensureSession, clearSession }));

describe('router', () => {
  beforeEach(() => {
    ensureSession.mockReset().mockResolvedValue(null);
  });
  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('opens public routes without a session check', async () => {
    await router.push('/wachtwoord-vergeten');
    expect(router.currentRoute.value.name).toBe('forgot-password');
    expect(ensureSession).not.toHaveBeenCalled();
  });

  it('opens the login screen without a session, also when the session cannot be read', async () => {
    await router.push('/inloggen');
    expect(router.currentRoute.value.name).toBe('login');
    await router.push('/wachtwoord-vergeten');
    ensureSession.mockRejectedValueOnce(new Error('offline'));
    await router.push('/inloggen');
    expect(router.currentRoute.value.name).toBe('login');
  });

  it('sends someone who is logged in already from the login screen to the page they wanted', async () => {
    router.addRoute({ path: '/bestemming', name: 'target', component: { template: '<p/>' }, meta: { public: true } });
    await router.push('/wachtwoord-vergeten');
    ensureSession.mockResolvedValue({ id: 'x', two_factor_required: false });
    await router.push('/inloggen?terug=/bestemming');
    expect(router.currentRoute.value.name).toBe('target');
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

  it('keeps the CRM screen and asks to log in when a save meets an ended session', async () => {
    ensureSession.mockResolvedValue({ permissions: [], two_factor_required: false });
    await router.push('/app/bestaat-niet/12/kopieren');
    expect(router.currentRoute.value.name).toBe('app-not-found');
    clearSession.mockClear();
    document.cookie = 'XSRF-TOKEN=t';
    const answers = [401, 200];
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>(() => Promise.resolve(new Response('{}', { status: answers.shift() ?? 500 }))),
    );
    const saved = api.request('/api/x', { method: 'PUT', body: {}, schema: z.unknown() });
    await vi.waitFor(() => {
      expect(loginQuestion.value).toBe(true);
    });
    answerLogin(true);
    await expect(saved).resolves.toEqual({});
    expect(clearSession).not.toHaveBeenCalled();
    expect(router.currentRoute.value.name).toBe('app-not-found');
  });

  it('lets a request that finds the ended session later wait for the same question', async () => {
    ensureSession.mockResolvedValue({ permissions: [], two_factor_required: false });
    await router.push('/app/bestaat-niet/13');
    clearSession.mockClear();
    document.cookie = 'XSRF-TOKEN=t';
    const fetchMock = vi.fn<typeof fetch>(() => Promise.resolve(new Response('{}', { status: 401 })));
    vi.stubGlobal('fetch', fetchMock);
    const saved = api.request('/api/x', { method: 'PUT', body: {}, schema: z.unknown() });
    await vi.waitFor(() => {
      expect(loginQuestion.value).toBe(true);
    });
    const refreshed = api.request('/api/y', { schema: z.unknown() });
    await vi.waitFor(() => {
      expect(fetchMock).toHaveBeenCalledTimes(2);
    });
    fetchMock.mockImplementation(() => Promise.resolve(new Response('{}', { status: 200 })));
    // The second 401 has reached the question as well before it is answered.
    await new Promise((resolve) => setTimeout(resolve));
    answerLogin(true);
    await expect(Promise.all([saved, refreshed])).resolves.toEqual([{}, {}]);
    expect(clearSession).not.toHaveBeenCalled();
    expect(router.currentRoute.value.name).toBe('app-not-found');
  });

  it('asks again for the next ended session after "Later" and a normal login', async () => {
    void askLogin(true);
    answerLogin(false);
    await expect(askLogin(false)).resolves.toBe(false);
    const waiting = askLogin(true);
    resetLogin();
    await expect(waiting).resolves.toBe(false);
    void askLogin(false);
    expect(loginQuestion.value).toBe(true);
    answerLogin(true);
  });

  it('opens a page for an unknown address', async () => {
    await router.push('/bestaat-niet');
    expect(router.currentRoute.value.name).toBe('not-found');
  });

  it('shows the message of a failed navigation when there is a screen already', async () => {
    ensureSession.mockRejectedValueOnce(new ApiError(503, 'Even niet bereikbaar.'));
    await expect(router.push('/app')).rejects.toThrow();
    expect(activeToasts.value.map((toast) => toast.message)).toContain('Even niet bereikbaar.');
    expect(failedNavigation.value).toBeNull();
  });
});
