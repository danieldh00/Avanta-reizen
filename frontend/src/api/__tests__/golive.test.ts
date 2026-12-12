import { afterEach, describe, expect, it, vi } from 'vitest';
import { getGoLiveCheck } from '../golive';

describe('getGoLiveCheck', () => {
  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('reads the check from /api/beheer/livegang', async () => {
    const fetchMock = vi
      .fn<typeof fetch>()
      .mockResolvedValue(new Response(JSON.stringify({ open: 0, groups: [] }), { status: 200 }));
    vi.stubGlobal('fetch', fetchMock);

    await expect(getGoLiveCheck()).resolves.toEqual({ open: 0, groups: [] });
    expect(fetchMock.mock.calls[0]?.[0]).toBe('/api/beheer/livegang');
  });
});
