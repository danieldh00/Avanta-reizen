import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { z } from 'zod';
import { ApiContractError, ApiError, ApiValidationError } from '../errors';
import { forgetPrefetched, startFirstLoadPrefetch } from '../first-load-prefetch';
import { api, onUnauthorized, readCookie } from '../http';

const okSchema = z.object({ ok: z.boolean() });

function json(status: number, body?: unknown): Response {
  return new Response(body === undefined ? null : JSON.stringify(body), { status });
}

function clearCookies(): void {
  for (const part of document.cookie.split(';')) {
    const name = part.split('=')[0]?.trim();
    if (name) document.cookie = `${name}=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/`;
  }
}

describe('api.request', () => {
  const fetchMock = vi.fn<typeof fetch>();

  beforeEach(() => {
    clearCookies();
    vi.stubGlobal('fetch', fetchMock);
  });

  afterEach(() => {
    fetchMock.mockReset();
    vi.unstubAllGlobals();
    onUnauthorized(undefined);
    forgetPrefetched();
  });

  it('returns the parsed answer of a GET without CSRF header', async () => {
    fetchMock.mockResolvedValueOnce(json(200, { ok: true }));

    await expect(api.request('/api/x', { schema: okSchema })).resolves.toEqual({ ok: true });

    const [path, init] = fetchMock.mock.calls[0] ?? [];
    expect(path).toBe('/api/x');
    expect(init?.credentials).toBe('same-origin');
    expect((init?.headers as Record<string, string>)['X-XSRF-TOKEN']).toBeUndefined();
  });

  it('turns a 429 into a Dutch message', async () => {
    fetchMock.mockResolvedValueOnce(json(429, { message: 'Too Many Attempts.' }));

    const error: unknown = await api.request('/api/x', { schema: okSchema }).catch((caught: unknown) => caught);

    expect(error).toBeInstanceOf(ApiError);
    expect((error as ApiError).status).toBe(429);
    expect((error as ApiError).message).toBe('Te veel pogingen. Wacht een minuut en probeer het opnieuw.');
  });

  it('fetches the CSRF cookie first and sends it back on a POST', async () => {
    fetchMock.mockImplementationOnce(() => {
      document.cookie = 'XSRF-TOKEN=abc%3D';
      return Promise.resolve(json(204));
    });
    fetchMock.mockResolvedValueOnce(json(200, { ok: true }));

    await api.request('/api/x', { method: 'POST', body: { a: 1 }, schema: okSchema });

    expect(fetchMock.mock.calls[0]?.[0]).toBe('/sanctum/csrf-cookie');
    const init = fetchMock.mock.calls[1]?.[1];
    const headers = init?.headers as Record<string, string>;
    expect(headers['X-XSRF-TOKEN']).toBe('abc=');
    expect(headers['Content-Type']).toBe('application/json');
    expect(init?.body).toBe('{"a":1}');
  });

  it('sends FormData as is, without a JSON Content-Type', async () => {
    document.cookie = 'XSRF-TOKEN=abc';
    fetchMock.mockResolvedValueOnce(json(200, { ok: true }));
    const form = new FormData();
    form.append('title', 'Kamp');

    await api.request('/api/x', { method: 'POST', body: form, schema: okSchema });

    const init = fetchMock.mock.calls[0]?.[1];
    expect(init?.body).toBe(form);
    expect((init?.headers as Record<string, string>)['Content-Type']).toBeUndefined();
  });

  it('refreshes the CSRF cookie and retries once on 419', async () => {
    document.cookie = 'XSRF-TOKEN=old';
    fetchMock
      .mockResolvedValueOnce(json(419, { message: 'CSRF token mismatch.' }))
      .mockResolvedValueOnce(json(204))
      .mockResolvedValueOnce(json(200, { ok: true }));

    await expect(api.request('/api/x', { method: 'DELETE', schema: okSchema })).resolves.toEqual({ ok: true });
    expect(fetchMock.mock.calls.map((call) => call[0])).toEqual(['/api/x', '/sanctum/csrf-cookie', '/api/x']);
  });

  it('calls the unauthorized handler and throws an ApiError on 401', async () => {
    const handler = vi.fn();
    onUnauthorized(handler);
    fetchMock.mockResolvedValueOnce(json(401, { message: 'Unauthenticated.' }));

    const error = await api.request('/api/x', { schema: okSchema }).catch((caught: unknown) => caught);

    expect(handler).toHaveBeenCalledOnce();
    expect(error).toBeInstanceOf(ApiError);
    expect((error as ApiError).status).toBe(401);
    expect((error as ApiError).message).toBe('Je sessie is verlopen. Log opnieuw in.');
  });

  it('skips the unauthorized handler when the caller handles 401 itself', async () => {
    const handler = vi.fn();
    onUnauthorized(handler);
    fetchMock.mockResolvedValueOnce(json(401));

    await expect(api.request('/api/user', { schema: okSchema, handleUnauthorized: false })).rejects.toThrow(ApiError);
    expect(handler).not.toHaveBeenCalled();
  });

  it('sends the request once more after logging in again', async () => {
    document.cookie = 'XSRF-TOKEN=t';
    const handler = vi.fn(() => Promise.resolve(true));
    onUnauthorized(handler);
    fetchMock.mockResolvedValueOnce(json(401)).mockResolvedValueOnce(json(200, { ok: true }));

    const saved = api.request('/api/x', { method: 'PUT', body: { title: 'Getypt' }, schema: okSchema });
    await expect(saved).resolves.toEqual({ ok: true });
    expect(handler).toHaveBeenCalledWith(true);
    expect(fetchMock.mock.calls.map((call) => call[1]?.body)).toEqual(['{"title":"Getypt"}', '{"title":"Getypt"}']);
  });

  it('says there is no connection when there is no answer, and leaves an aborted request alone', async () => {
    fetchMock.mockRejectedValueOnce(new TypeError('Failed to fetch'));
    await expect(api.request('/api/x', { schema: okSchema })).rejects.toThrow('Geen verbinding met de server.');
    const aborted = new DOMException('stop', 'AbortError');
    fetchMock.mockRejectedValueOnce(aborted);
    await expect(api.request('/api/x', { schema: okSchema })).rejects.toBe(aborted);
  });

  it('says so too for a GET the first load started and for the CSRF cookie before a save', async () => {
    fetchMock.mockRejectedValue(new TypeError('Failed to fetch'));
    startFirstLoadPrefetch({ pathname: '/app', search: '' }, performance.now());
    await expect(api.request('/api/user', { schema: okSchema })).rejects.toThrow('Geen verbinding met de server.');
    await expect(api.request('/api/x', { method: 'POST', schema: okSchema })).rejects.toThrow('Geen verbinding');
    expect(fetchMock).toHaveBeenLastCalledWith('/sanctum/csrf-cookie', expect.anything());
  });

  it('turns a 422 into field errors', async () => {
    document.cookie = 'XSRF-TOKEN=t';
    fetchMock.mockResolvedValueOnce(json(422, { message: 'Ongeldig.', errors: { email: ['Verplicht.'] } }));

    const error = await api.request('/api/x', { method: 'POST', schema: okSchema }).catch((caught: unknown) => caught);

    expect(error).toBeInstanceOf(ApiValidationError);
    expect((error as ApiValidationError).fieldErrors).toEqual({ email: ['Verplicht.'] });
  });

  it('uses a generic message when the error body is not JSON', async () => {
    fetchMock.mockResolvedValueOnce(new Response('<html>', { status: 500 }));

    await expect(api.request('/api/x', { schema: okSchema })).rejects.toThrow('Er ging iets mis op de server.');
  });

  it('gives a 422 without errors an empty field list', async () => {
    document.cookie = 'XSRF-TOKEN=t';
    fetchMock.mockResolvedValueOnce(json(422));

    const error = await api.request('/api/x', { method: 'PUT', schema: okSchema }).catch((caught: unknown) => caught);
    expect((error as ApiValidationError).fieldErrors).toEqual({});
  });

  it('throws an ApiContractError when the answer does not match the schema', async () => {
    fetchMock.mockResolvedValueOnce(json(200, { ok: 'yes' }));

    const error = await api.request('/api/x', { schema: okSchema }).catch((caught: unknown) => caught);

    expect(error).toBeInstanceOf(ApiContractError);
    expect((error as ApiContractError).path).toBe('/api/x');
    expect((error as ApiContractError).issues.length).toBeGreaterThan(0);
  });

  it('accepts 204 as undefined and passes the abort signal', async () => {
    const controller = new AbortController();
    fetchMock.mockResolvedValueOnce(json(204));

    await expect(api.request('/api/x', { schema: z.undefined(), signal: controller.signal })).resolves.toBeUndefined();
    expect(fetchMock.mock.calls[0]?.[1]?.signal).toBe(controller.signal);
  });

  it('takes a GET that the first load already started, once, with the same checks', async () => {
    fetchMock.mockImplementation((path) =>
      Promise.resolve(path === '/api/user' ? json(401, { message: 'Unauthenticated.' }) : json(200, { ok: true })),
    );
    startFirstLoadPrefetch({ pathname: '/app/gebruikers', search: '' }, performance.now());
    expect(fetchMock).toHaveBeenCalledTimes(2);
    fetchMock.mockImplementation(() => Promise.resolve(json(200, { ok: false })));

    // The 401 comes from the answer that was already started.
    await expect(api.request('/api/user', { schema: okSchema, handleUnauthorized: false })).rejects.toMatchObject({
      status: 401,
    });
    await expect(api.request('/api/gebruikers', { schema: okSchema })).resolves.toEqual({ ok: true });
    // A second request for the same path goes over the network.
    await expect(api.request('/api/gebruikers', { schema: okSchema })).resolves.toEqual({ ok: false });
    expect(fetchMock).toHaveBeenCalledTimes(3);
  });

  it('drops started answers after a request that changes data, such as logging in', async () => {
    fetchMock.mockImplementation(() => Promise.resolve(json(401, { message: 'Unauthenticated.' })));
    startFirstLoadPrefetch({ pathname: '/app/reisleiders', search: '' }, performance.now());
    document.cookie = 'XSRF-TOKEN=t';
    fetchMock.mockImplementation(() => Promise.resolve(json(200, { ok: true })));

    await api.request('/login', { method: 'POST', body: {}, schema: okSchema });
    // The 401 started before logging in is gone: the screen asks again and gets the real answer.
    await expect(api.request('/api/reisleiders', { schema: okSchema })).resolves.toEqual({ ok: true });
  });

  it('never serves another method from a started answer, and forgets the answer after it', async () => {
    fetchMock.mockImplementation(() => Promise.resolve(json(200, { ok: true })));
    startFirstLoadPrefetch({ pathname: '/app/reisleiders', search: '' }, performance.now());
    document.cookie = 'XSRF-TOKEN=t';
    fetchMock.mockImplementation(() => Promise.resolve(json(200, { ok: false })));

    await expect(api.request('/api/reisleiders', { method: 'POST', schema: okSchema })).resolves.toEqual({
      ok: false,
    });
    await expect(api.request('/api/reisleiders', { schema: okSchema })).resolves.toEqual({ ok: false });
  });
});

describe('readCookie', () => {
  it('finds a cookie among others and returns undefined when absent', () => {
    clearCookies();
    document.cookie = 'a=1';
    document.cookie = 'b=x%20y';
    expect(readCookie('b')).toBe('x y');
    expect(readCookie('c')).toBeUndefined();
  });
});
