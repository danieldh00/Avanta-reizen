import { afterEach, describe, expect, it, vi } from 'vitest';
import { api } from '../http';
import {
  createInfobrief,
  infobriefOverviewUrl,
  listInfobriefTrips,
  retryInfobrief,
  sendInfobrief,
  sendInfobriefTest,
} from '../infobrief';

describe('infobrief api', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('reads the departures to choose from', async () => {
    const trip = {
      id: '01a26938-0000-7000-8000-000000000002',
      title: 'Noorwegen',
      code: null,
      departure_date: '2027-07-01',
    };
    const request = vi.spyOn(api, 'request').mockResolvedValue({ items: [trip] });
    await expect(listInfobriefTrips()).resolves.toEqual([trip]);
    expect(request).toHaveBeenCalledWith('/api/infobrieven/reizen', expect.anything());
  });

  it('sends only after confirmation and gives the message back', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue({ message: 'De infobrief wordt verstuurd.' });
    await expect(sendInfobrief('abc')).resolves.toBe('De infobrief wordt verstuurd.');
    expect(request).toHaveBeenCalledWith(
      '/api/infobrieven/abc/verzenden',
      expect.objectContaining({ method: 'POST', body: { confirm: true } }),
    );
  });

  it('posts the test mail and the retry to their own addresses', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue({ message: 'ok' });
    await sendInfobriefTest('abc');
    await retryInfobrief('abc');
    expect(request.mock.calls.map((call) => call[0])).toEqual([
      '/api/infobrieven/abc/testmail',
      '/api/infobrieven/abc/opnieuw',
    ]);
  });

  it('creates a draft for a departure', async () => {
    vi.spyOn(api, 'request').mockResolvedValue({ id: 'x' });
    await expect(createInfobrief({ trip_id: 'x', subject: 's' })).resolves.toEqual({ id: 'x' });
  });

  it('builds an .xlsx address for the overview', () => {
    expect(infobriefOverviewUrl('abc')).toBe('/api/infobrieven/abc.xlsx');
  });
});
