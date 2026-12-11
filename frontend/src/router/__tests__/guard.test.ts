import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { RouteLocationNormalized } from 'vue-router';
import { authGuard, LOGIN_ROUTE, NO_ACCESS_ROUTE } from '../guard';

const ensureSession = vi.hoisted(() => vi.fn());
vi.mock('@/session', () => ({ ensureSession }));

function route(fullPath: string, meta: Record<string, unknown> = {}): RouteLocationNormalized {
  return { fullPath, meta } as unknown as RouteLocationNormalized;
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

  it('asks a visitor to log in before checking the right', async () => {
    ensureSession.mockResolvedValueOnce(null);
    await expect(authGuard(route('/app/reizen', { permission: 'reizen' }))).resolves.toMatchObject({
      name: LOGIN_ROUTE,
    });
  });
});
