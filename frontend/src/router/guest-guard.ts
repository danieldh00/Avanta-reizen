import type { RouteLocationNormalized } from 'vue-router';
import { ensureSession } from '@/session';
import { safeRedirect } from './safe-redirect';

/**
 * The login screen is for visitors without a session: someone who is logged in already (in another tab, or with the
 * back button) goes on to the page they wanted. When the session cannot be read the login screen just opens.
 */
export async function guestGuard(to: RouteLocationNormalized): Promise<true | string> {
  try {
    return (await ensureSession()) === null ? true : safeRedirect(to.query.terug, '/app');
  } catch {
    return true;
  }
}
