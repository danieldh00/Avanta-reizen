/**
 * Starts the GET requests of the first screen as soon as the page loads (opening a link, a bookmark or F5), before
 * the main bundle is downloaded and run: the session check GET /api/user and the data the screen asks for first.
 * index.html loads src/prefetch.ts (this module only, about a kilobyte) as a second entry next to the main bundle,
 * so these requests run in parallel with the download of the code instead of after it.
 *
 * api.request takes a started answer when a GET asks for exactly that path (once, and only shortly after the page
 * load, and only until the first request that changes data, such as logging in); every other request, and every
 * later visit to a screen, goes over the network as before. A path that the
 * screen does not ask for (for example after a change of its API client) costs one unused request, nothing more.
 *
 * Only on CRM paths (/app) without a query string: the public screens (login, password) do not need the session, and
 * a screen with filters in its URL asks for other data. This module and src/api/http.ts are the only places that
 * call fetch (tools/stack-guards.js).
 */

/** Path of the session check (CurrentUserController). */
export const SESSION_PATH = '/api/user';

/** Headers of every API request: a JSON answer, and a 401 instead of a redirect when not logged in. */
export const API_HEADERS: Readonly<Record<string, string>> = {
  Accept: 'application/json',
  'X-Requested-With': 'XMLHttpRequest',
};

/** A started answer is only used this long after the page load; after that the screen asks again. */
export const PREFETCH_MAX_AGE_MS = 10_000;

const CRM_PATH = /^\/app(\/|$)/;

/**
 * The first data request of each CRM screen, as its API client sends it without filters (the test
 * first-load-prefetch.test.ts calls each client and compares). A new list screen adds a line here.
 */
const SCREEN_DATA: readonly { path: RegExp; requests: (match: RegExpMatchArray) => string[] }[] = [
  { path: /^\/app\/gebruikers\/?$/, requests: () => ['/api/gebruikers'] },
  { path: /^\/app\/deelnemers\/?$/, requests: () => ['/api/deelnemers?pagina=1'] },
  { path: /^\/app\/reisleiders\/?$/, requests: () => ['/api/reisleiders'] },
  { path: /^\/app\/reistypes-en-landen\/?$/, requests: () => ['/api/reistypes-en-landen'] },
  { path: /^\/app\/auditlog\/?$/, requests: () => ['/api/auditlog', '/api/auditlog/keuzes'] },
  { path: /^\/app\/fotobibliotheek\/?$/, requests: () => ['/api/media?pagina=1'] },
  { path: /^\/app\/paginas\/?$/, requests: () => ['/api/paginas'] },
  { path: /^\/app\/blog\/?$/, requests: () => ['/api/blog?status=alle&pagina=1'] },
  { path: /^\/app\/beheer\/livegang\/?$/, requests: () => ['/api/beheer/livegang'] },
  { path: /^\/app\/beheer\/servertaken\/?$/, requests: () => ['/api/beheer/servertaken'] },
  {
    path: /^\/app\/beheer\/instellingen(?:\/([a-z0-9-]+)\/([a-z0-9-]+))?\/?$/,
    requests: ([, group, section]) =>
      group === undefined || section === undefined
        ? ['/api/instellingen']
        : ['/api/instellingen', `/api/instellingen/${group}/${section}`],
  },
];

const pending = new Map<string, Promise<Response>>();
let startedAt = 0;

/** The API paths to start for a page: the session check plus the screen's first data; none outside /app. */
export function firstLoadRequests(pathname: string, search: string): string[] {
  if (!CRM_PATH.test(pathname)) return [];
  if (search !== '' && search !== '?') return [SESSION_PATH];
  for (const screen of SCREEN_DATA) {
    const match = pathname.match(screen.path);
    if (match !== null) return [SESSION_PATH, ...screen.requests(match)];
  }
  return [SESSION_PATH];
}

/** Start the requests of the first screen; does nothing when they were already started. */
export function startFirstLoadPrefetch(location: { pathname: string; search: string }, now: number): void {
  if (pending.size > 0) return;
  startedAt = now;
  for (const path of firstLoadRequests(location.pathname, location.search)) {
    const request = fetch(path, { credentials: 'same-origin', headers: { ...API_HEADERS } });
    // A network error surfaces where the answer is taken (api.request); never as an unhandled rejection meanwhile.
    request.catch(() => undefined);
    pending.set(path, request);
  }
}

/** The started answer for this path, at most once and only shortly after the page load; otherwise undefined. */
export function takePrefetched(path: string, now: number): Promise<Response> | undefined {
  const request = pending.get(path);
  if (request === undefined) return undefined;
  pending.delete(path);
  return now - startedAt <= PREFETCH_MAX_AGE_MS ? request : undefined;
}

/** Drop every started answer that was not taken; api.request calls it before every request that changes data. */
export function forgetPrefetched(): void {
  pending.clear();
}
