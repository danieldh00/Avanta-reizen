/**
 * Starts GET /api/user as soon as the page loads, before the main bundle is downloaded and run. index.html loads
 * src/prefetch.ts (this module only, a few hundred bytes) as a second entry next to the main bundle, so the session
 * check runs in parallel with the download instead of after it. session.ts takes the answer once; every later check
 * (after a logout or a 401) goes through api.request as before.
 *
 * Only on CRM paths (/app): the public screens (login, password) do not need the session and must not send a request
 * that answers 401. This module and src/api/http.ts are the only places that call fetch (tools/stack-guards.js).
 */

/** Path of the session check (CurrentUserController). */
export const SESSION_PATH = '/api/user';

/** Headers of every API request: a JSON answer, and a 401 instead of a redirect when not logged in. */
export const API_HEADERS: Readonly<Record<string, string>> = {
  Accept: 'application/json',
  'X-Requested-With': 'XMLHttpRequest',
};

const CRM_PATH = /^\/app(\/|$)/;

let pending: Promise<Response> | undefined;

/** Start the session request when the page is a CRM screen; does nothing elsewhere or when one is already running. */
export function startSessionPrefetch(pathname: string): void {
  if (pending !== undefined || !CRM_PATH.test(pathname)) return;
  pending = fetch(SESSION_PATH, { credentials: 'same-origin', headers: { ...API_HEADERS } });
  // A network error surfaces where the answer is taken (ensureSession); never as an unhandled rejection meanwhile.
  pending.catch(() => undefined);
}

/** The started request, at most once; undefined when none was started or it was already taken. */
export function takeSessionPrefetch(): Promise<Response> | undefined {
  const taken = pending;
  pending = undefined;
  return taken;
}
