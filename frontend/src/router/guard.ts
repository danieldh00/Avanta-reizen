import type { RouteLocationNormalized, RouteLocationRaw } from 'vue-router';
import { can, canEverywhere } from '@/permissions';
import { ensureSession } from '@/session';

export const LOGIN_ROUTE = 'login';
export const NO_ACCESS_ROUTE = 'no-access';
export const ACCOUNT_ROUTE = 'account';

/**
 * Routes are private unless meta.public is set. A visitor without a session goes to the login screen with the
 * page they wanted as return path. A route with meta.permission also needs that right; without it the user lands on
 * the no-access screen (the server refuses the data anyway, this only avoids an empty screen).
 * When two-factor authentication is mandatory for the user and not set up yet, every private route leads to Mijn
 * account until it is (the server refuses the data anyway, see RequireTwoFactor).
 */
export async function authGuard(to: RouteLocationNormalized): Promise<true | RouteLocationRaw> {
  if (to.meta.public === true) return true;
  const user = await ensureSession();
  if (user === null) return { name: LOGIN_ROUTE, query: { terug: to.fullPath } };
  if (user.two_factor_required && !user.two_factor_enabled && to.name !== ACCOUNT_ROUTE) {
    return { name: ACCOUNT_ROUTE, query: { tweestap: 'verplicht' } };
  }
  const allowed = to.meta.everywhere === true ? canEverywhere : can;
  if (to.meta.permission !== undefined && !allowed(user, to.meta.permission)) return { name: NO_ACCESS_ROUTE };
  return true;
}
