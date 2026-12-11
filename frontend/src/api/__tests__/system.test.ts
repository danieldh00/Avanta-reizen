import { afterEach, describe, expect, it, vi } from 'vitest';
import { getStatus } from '../system';

describe('getStatus', () => {
  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('reads name and version from /api/status', async () => {
    const fetchMock = vi
      .fn<typeof fetch>()
      .mockResolvedValue(new Response(JSON.stringify({ name: 'Avanta Reizen', version: 'dev' }), { status: 200 }));
    vi.stubGlobal('fetch', fetchMock);

    await expect(getStatus()).resolves.toEqual({ name: 'Avanta Reizen', version: 'dev' });
    expect(fetchMock.mock.calls[0]?.[0]).toBe('/api/status');
  });
});
