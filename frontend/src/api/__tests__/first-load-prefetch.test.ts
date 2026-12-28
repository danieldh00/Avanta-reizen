import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { listAudit, auditChoices, EMPTY_AUDIT_FILTER } from '../audit';
import { listCategories } from '../categories';
import {
  API_HEADERS,
  firstLoadRequests,
  forgetPrefetched,
  PREFETCH_MAX_AGE_MS,
  SESSION_PATH,
  startFirstLoadPrefetch,
  takePrefetched,
} from '../first-load-prefetch';
import { getGoLiveCheck } from '../golive';
import { listGuides } from '../guides';
import { getHostTasks } from '../host-tasks';
import { listMedia } from '../media';
import { listPages } from '../pages';
import { listPersons } from '../persons';
import { listPosts } from '../posts';
import { getSettingGroups, getSettingSection } from '../settings';
import { listUsers } from '../users';

describe('first-load prefetch', () => {
  const fetchMock = vi.fn<typeof fetch>();

  beforeEach(() => {
    vi.stubGlobal('fetch', fetchMock);
    fetchMock.mockImplementation(() => Promise.resolve(new Response('{}')));
  });

  afterEach(() => {
    forgetPrefetched();
    fetchMock.mockReset();
    vi.unstubAllGlobals();
  });

  it('starts the session check and the screen data with the JSON headers and the session cookie', async () => {
    startFirstLoadPrefetch({ pathname: '/app/deelnemers/', search: '' }, 0);

    expect(fetchMock.mock.calls.map(([path]) => path)).toEqual([SESSION_PATH, '/api/deelnemers?pagina=1']);
    for (const [, init] of fetchMock.mock.calls) {
      expect(init).toEqual({ credentials: 'same-origin', headers: { ...API_HEADERS } });
    }
    await expect(takePrefetched(SESSION_PATH, 100)).resolves.toBeInstanceOf(Response);
  });

  it('gives each answer only once', () => {
    startFirstLoadPrefetch({ pathname: '/app', search: '' }, 0);

    expect(takePrefetched(SESSION_PATH, 1)).toBeDefined();
    expect(takePrefetched(SESSION_PATH, 2)).toBeUndefined();
    expect(takePrefetched('/api/other', 3)).toBeUndefined();
  });

  it('drops an answer that is taken too long after the page load', () => {
    startFirstLoadPrefetch({ pathname: '/app/gebruikers', search: '' }, 1000);

    expect(takePrefetched('/api/gebruikers', 1000 + PREFETCH_MAX_AGE_MS + 1)).toBeUndefined();
    expect(takePrefetched(SESSION_PATH, 1000 + PREFETCH_MAX_AGE_MS)).toBeDefined();
  });

  it('does not start twice', () => {
    startFirstLoadPrefetch({ pathname: '/app', search: '' }, 0);
    startFirstLoadPrefetch({ pathname: '/app/gebruikers', search: '' }, 0);

    expect(fetchMock).toHaveBeenCalledOnce();
  });

  it.each(['/inloggen', '/wachtwoord-vergeten', '/', '/application', '/componenten'])(
    'sends nothing on the public path %s',
    (pathname) => {
      startFirstLoadPrefetch({ pathname, search: '' }, 0);
      expect(fetchMock).not.toHaveBeenCalled();
    },
  );

  it('only checks the session when the URL has filters or the screen is not in the list', () => {
    expect(firstLoadRequests('/app/deelnemers', '?zoek=jan')).toEqual([SESSION_PATH]);
    expect(firstLoadRequests('/app/deelnemers/0b5e8f1c-3c3a-4f7e-9a51-2c9d6f0e4b11', '')).toEqual([SESSION_PATH]);
    expect(firstLoadRequests('/app/account', '')).toEqual([SESSION_PATH]);
    expect(firstLoadRequests('/app/beheer/instellingen', '')).toEqual([SESSION_PATH, '/api/instellingen']);
  });

  it('keeps a network error for whoever takes the answer, without an unhandled rejection', async () => {
    fetchMock.mockImplementation(() => Promise.reject(new TypeError('Failed to fetch')));
    startFirstLoadPrefetch({ pathname: '/app', search: '' }, 0);

    await expect(takePrefetched(SESSION_PATH, 1)).rejects.toThrow('Failed to fetch');
  });

  /** The path each screen's API client asks for first, without filters; the prefetch must start exactly that. */
  const screens: [string, () => Promise<unknown>][] = [
    ['/app/gebruikers', () => listUsers()],
    ['/app/deelnemers', () => listPersons({ search: '', duplicates: false, page: 1 })],
    ['/app/reisleiders', () => listGuides()],
    ['/app/reistypes-en-landen', () => listCategories()],
    ['/app/auditlog', () => Promise.all([listAudit(EMPTY_AUDIT_FILTER, 1), auditChoices()])],
    ['/app/fotobibliotheek', () => listMedia({ search: '', page: 1 })],
    ['/app/paginas', () => listPages()],
    ['/app/blog', () => listPosts({ search: '', status: 'alle', page: 1 })],
    ['/app/beheer/livegang', () => getGoLiveCheck()],
    ['/app/beheer/servertaken', () => getHostTasks()],
    [
      '/app/beheer/instellingen/organisatie/contact',
      () => Promise.all([getSettingGroups(), getSettingSection('organisatie', 'contact')]),
    ],
  ];

  it.each(screens)('starts exactly what the API client of %s asks for', async (pathname, load) => {
    await load().catch(() => undefined);
    const asked = fetchMock.mock.calls.map(([path]) => path);

    expect(firstLoadRequests(pathname, '')).toEqual([SESSION_PATH, ...asked]);
  });
});
