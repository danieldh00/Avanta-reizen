import { afterEach, describe, expect, it, vi } from 'vitest';
import { getOverview } from '../overview';
import { searchCrm } from '../search';

describe('overview and search api', () => {
  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('reads the overview from /api/overzicht', async () => {
    const body = { todo: [], departures: null, activity: null, guide: null, failed: [] };
    const fetchMock = vi.fn<typeof fetch>().mockResolvedValue(new Response(JSON.stringify(body), { status: 200 }));
    vi.stubGlobal('fetch', fetchMock);

    await expect(getOverview()).resolves.toEqual(body);
    expect(fetchMock.mock.calls[0]?.[0]).toBe('/api/overzicht');
  });

  it('encodes the search term', async () => {
    const body = { q: 'a&b', too_short: false, searchable: true, groups: [] };
    const fetchMock = vi.fn<typeof fetch>().mockResolvedValue(new Response(JSON.stringify(body), { status: 200 }));
    vi.stubGlobal('fetch', fetchMock);

    await searchCrm('a&b');
    expect(fetchMock.mock.calls[0]?.[0]).toBe('/api/zoeken?q=a%26b');
  });
});
