import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { RouteLocationNormalized } from 'vue-router';
import { ACCOUNT_ROUTE, authGuard, LOGIN_ROUTE, NO_ACCESS_ROUTE } from '../guard';

const ensureSession = vi.hoisted(() => vi.fn());
vi.mock('@/session', () => ({ ensureSession }));

function route(fullPath: string, meta: Record<string, unknown> = {}, name?: string): RouteLocationNormalized {
  return { fullPath, meta, name } as unknown as RouteLocationNormalized;
}

describe('authGuard', () => {
  beforeEach(() => {
    ensureSession.mockReset();
  });

  it('lets public routes through without checking the session', async () => {
    await expect(authGuard(route('/inloggen', { public: true }))).resolves.toBe(true);
    expect(ensureSession).not.toHaveBeenCalled();
  });

  it('lets a logged-in user through on a private route', async () => {
    ensureSession.mockResolvedValueOnce({ id: 'x', name: 'A', email: 'a@example.com', permissions: [] });
    await expect(authGuard(route('/app'))).resolves.toBe(true);
  });

  it('sends a visitor to the login screen with the return path', async () => {
    ensureSession.mockResolvedValueOnce(null);
    await expect(authGuard(route('/app/reizen?x=1'))).resolves.toEqual({
      name: LOGIN_ROUTE,
      query: { terug: '/app/reizen?x=1' },
    });
  });

  it('lets a user with the right through on a route that needs it', async () => {
    ensureSession.mockResolvedValueOnce({ permissions: ['reizen'] });
    await expect(authGuard(route('/app/reizen', { permission: 'reizen' }))).resolves.toBe(true);
  });

  it('sends a user without the right to the no-access screen', async () => {
    ensureSession.mockResolvedValueOnce({ permissions: ['content'] });
    await expect(authGuard(route('/app/reizen', { permission: 'reizen' }))).resolves.toEqual({
      name: NO_ACCESS_ROUTE,
    });
  });

  it('closes a screen over all trips for a tour leader', async () => {
    const persons = route('/app/deelnemers', { permission: 'deelnemers', everywhere: true });
    ensureSession.mockResolvedValueOnce({ permissions: ['deelnemers'], trip_scoped: true });
    await expect(authGuard(persons)).resolves.toEqual({ name: NO_ACCESS_ROUTE });
    ensureSession.mockResolvedValueOnce({ permissions: ['deelnemers'], trip_scoped: false });
    await expect(authGuard(persons)).resolves.toBe(true);
  });

  it('asks a visitor to log in before checking the right', async () => {
    ensureSession.mockResolvedValueOnce(null);
    await expect(authGuard(route('/app/reizen', { permission: 'reizen' }))).resolves.toMatchObject({
      name: LOGIN_ROUTE,
    });
  });

  it('sends a user who must use 2FA but has not set it up to Mijn account', async () => {
    const pending = { permissions: ['reizen'], two_factor_required: true, two_factor_enabled: false };
    ensureSession.mockResolvedValueOnce(pending);
    await expect(authGuard(route('/app/reizen'))).resolves.toEqual({
      name: ACCOUNT_ROUTE,
      query: { tweestap: 'verplicht' },
    });
    ensureSession.mockResolvedValueOnce(pending);
    await expect(authGuard(route('/app/account', {}, ACCOUNT_ROUTE))).resolves.toBe(true);
    ensureSession.mockResolvedValueOnce({ ...pending, two_factor_enabled: true });
    await expect(authGuard(route('/app/reizen'))).resolves.toBe(true);
  });
});
