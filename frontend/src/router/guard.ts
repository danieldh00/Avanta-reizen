import type { RouteLocationNormalized, RouteLocationRaw } from 'vue-router';
import { ensureSession } from '@/session';

export const LOGIN_ROUTE = 'login';

/**
 * Routes are private unless meta.public is set. A visitor without a session goes to the login screen with the
 * page they wanted as return path. (A 2FA step is added here once 2FA is switched on, see ADR 0007.)
 */
export async function authGuard(to: RouteLocationNormalized): Promise<true | RouteLocationRaw> {
  if (to.meta.public === true) return true;
  const user = await ensureSession();
  if (user !== null) return true;
  return { name: LOGIN_ROUTE, query: { terug: to.fullPath } };
}
