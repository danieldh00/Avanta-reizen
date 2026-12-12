import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { addBookingNote, bookingResponseSchema, changeBookingStatus, getBooking, listBookings } from '../bookings';
import { api } from '../http';

const example = bookingResponseSchema.parse(
  JSON.parse(
    readFileSync(join(import.meta.dirname, '..', '..', '..', '..', 'contracts', 'bookings.show.json'), 'utf8'),
  ) as unknown,
).data;

describe('bookings api', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('lists with status, trip, search and page in the query', async () => {
    const page = { items: [], page: 1, pages: 1, total: 0, counts: [] };
    const request = vi.spyOn(api, 'request').mockResolvedValue(page);
    await expect(
      listBookings({ status: 'nieuw', trip: example.trip?.id ?? '', search: ' bakker ', page: 2 }),
    ).resolves.toEqual(page);
    expect(request).toHaveBeenCalledWith(
      `/api/aanmeldingen?pagina=2&status=nieuw&reis=${example.trip?.id ?? ''}&zoek=bakker`,
      expect.anything(),
    );
    await listBookings({ status: '', trip: '', search: '  ', page: 1 });
    expect(request).toHaveBeenLastCalledWith('/api/aanmeldingen?pagina=1', expect.anything());
  });

  it('reads a booking, changes its status and adds a note', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue({ data: example });
    await expect(getBooking(example.id)).resolves.toEqual(example);
    expect(request).toHaveBeenLastCalledWith(`/api/aanmeldingen/${example.id}`, expect.anything());

    const change = { from: 'nieuw', to: 'bevestigd', note: '' } as const;
    await changeBookingStatus(example.id, change);
    expect(request).toHaveBeenLastCalledWith(
      `/api/aanmeldingen/${example.id}/status`,
      expect.objectContaining({ method: 'POST', body: change }),
    );

    await addBookingNote(example.id, 'Belt terug');
    expect(request).toHaveBeenLastCalledWith(
      `/api/aanmeldingen/${example.id}/notities`,
      expect.objectContaining({ method: 'POST', body: { note: 'Belt terug' } }),
    );
  });
});
