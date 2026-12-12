import { afterEach, describe, expect, it, vi } from 'vitest';
import { checkCaptchaSecret, getCaptchaStatus } from '../captcha';

function respond(body: unknown) {
  const fetchMock = vi.fn<typeof fetch>().mockResolvedValue(new Response(JSON.stringify(body), { status: 200 }));
  vi.stubGlobal('fetch', fetchMock);
  return fetchMock;
}

describe('captcha API', () => {
  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('reads the status', async () => {
    const fetchMock = respond({ active: false, recent: [] });
    await expect(getCaptchaStatus()).resolves.toEqual({ active: false, recent: [] });
    expect(fetchMock.mock.calls[0]?.[0]).toBe('/api/beheer/captcha');
  });

  it('asks for the check of the secret with a POST', async () => {
    const fetchMock = respond({ result: 'not_set', message: 'Nog geen sleutel.' });
    await expect(checkCaptchaSecret()).resolves.toEqual({ result: 'not_set', message: 'Nog geen sleutel.' });
    expect(fetchMock.mock.calls.at(-1)?.[0]).toBe('/api/beheer/captcha/controleren');
    expect(fetchMock.mock.calls.at(-1)?.[1]?.method).toBe('POST');
  });
});
