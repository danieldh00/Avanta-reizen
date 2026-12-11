import type { RouteLocationNormalized, RouteLocationRaw } from 'vue-router';
import { can } from '@/permissions';
import { ensureSession } from '@/session';

export const LOGIN_ROUTE = 'login';
export const NO_ACCESS_ROUTE = 'no-access';

/**
 * Routes are private unless meta.public is set. A visitor without a session goes to the login screen with the
 * page they wanted as return path. A route with meta.permission also needs that right; without it the user lands on
 * the no-access screen (the server refuses the data anyway, this only avoids an empty screen).
 * (A 2FA step is added here once 2FA is switched on, see ADR 0007.)
 */
export async function authGuard(to: RouteLocationNormalized): Promise<true | RouteLocationRaw> {
  if (to.meta.public === true) return true;
  const user = await ensureSession();
  if (user === null) return { name: LOGIN_ROUTE, query: { terug: to.fullPath } };
  if (to.meta.permission !== undefined && !can(user, to.meta.permission)) return { name: NO_ACCESS_ROUTE };
  return true;
}
