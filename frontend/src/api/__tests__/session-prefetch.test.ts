import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { API_HEADERS, SESSION_PATH, startSessionPrefetch, takeSessionPrefetch } from '../session-prefetch';

describe('session prefetch', () => {
  const fetchMock = vi.fn<typeof fetch>();

  beforeEach(() => {
    vi.stubGlobal('fetch', fetchMock);
    void takeSessionPrefetch()?.catch(() => undefined);
  });

  afterEach(() => {
    fetchMock.mockReset();
    vi.unstubAllGlobals();
  });

  it('starts GET /api/user on a CRM path, with the JSON headers and the session cookie', async () => {
    const response = new Response('{}', { status: 200 });
    fetchMock.mockResolvedValueOnce(response);

    startSessionPrefetch('/app/deelnemers/');

    expect(fetchMock).toHaveBeenCalledOnce();
    const [path, init] = fetchMock.mock.calls[0] ?? [];
    expect(path).toBe(SESSION_PATH);
    expect(init).toEqual({ credentials: 'same-origin', headers: { ...API_HEADERS } });
    await expect(takeSessionPrefetch()).resolves.toBe(response);
  });

  it('gives the answer only once', () => {
    fetchMock.mockResolvedValueOnce(new Response('{}'));
    startSessionPrefetch('/app');

    expect(takeSessionPrefetch()).toBeDefined();
    expect(takeSessionPrefetch()).toBeUndefined();
  });

  it('does not start twice while a request is waiting', () => {
    fetchMock.mockResolvedValue(new Response('{}'));
    startSessionPrefetch('/app');
    startSessionPrefetch('/app/gebruikers');

    expect(fetchMock).toHaveBeenCalledOnce();
  });

  it.each(['/inloggen', '/wachtwoord-vergeten', '/', '/application', '/componenten'])(
    'sends nothing on the public path %s',
    (pathname) => {
      startSessionPrefetch(pathname);

      expect(fetchMock).not.toHaveBeenCalled();
      expect(takeSessionPrefetch()).toBeUndefined();
    },
  );

  it('keeps a network error for whoever takes the answer, without an unhandled rejection', async () => {
    fetchMock.mockRejectedValueOnce(new TypeError('Failed to fetch'));
    startSessionPrefetch('/app');

    await expect(takeSessionPrefetch()).rejects.toThrow('Failed to fetch');
  });
});
