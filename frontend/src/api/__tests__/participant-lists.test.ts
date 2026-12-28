import { afterEach, describe, expect, it, vi } from 'vitest';
import { listParticipantLists, participantListUrl } from '../participant-lists';

describe('participant lists api', () => {
  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('reads the overview from /api/deelnemerslijsten', async () => {
    const body = { items: [], earlier: false, limited: true, window: 'vanaf 14 dagen', categories: [] };
    const fetchMock = vi.fn<typeof fetch>().mockResolvedValue(new Response(JSON.stringify(body), { status: 200 }));
    vi.stubGlobal('fetch', fetchMock);

    await expect(listParticipantLists()).resolves.toEqual(body);
    expect(fetchMock.mock.calls[0]?.[0]).toBe('/api/deelnemerslijsten');
    fetchMock.mockResolvedValue(new Response(JSON.stringify(body), { status: 200 }));
    await listParticipantLists(true);
    expect(fetchMock.mock.calls[1]?.[0]).toBe('/api/deelnemerslijsten?eerder=1');
  });

  it('builds an .xlsx address with the chosen categories', () => {
    expect(participantListUrl('abc', [])).toBe('/api/deelnemerslijsten/abc.xlsx');
    expect(participantListUrl('abc', ['identiteit', 'religie'])).toBe(
      '/api/deelnemerslijsten/abc.xlsx?identiteit=1&religie=1',
    );
  });
});
