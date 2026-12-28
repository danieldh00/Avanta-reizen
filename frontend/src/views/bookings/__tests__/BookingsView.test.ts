import type * as BookingsApi from '@/api/bookings';
import type { TripOption } from '@/api/bookings';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter, type Router } from 'vue-router';
import { formatDate } from '@/components';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import BookingsView from '../BookingsView.vue';
import { BOOKING_ID, booking, summary } from './fixtures';

const api = vi.hoisted(() => ({
  listBookings: vi.fn(),
  listBookingTrips: vi.fn(() => Promise.resolve<TripOption[]>([])),
  getBooking: vi.fn(),
}));
vi.mock('@/api/bookings', async (original) => ({ ...(await original<typeof BookingsApi>()), ...api }));

const COUNTS = [
  { value: 'nieuw', label: 'Nieuw', total: 1 },
  { value: 'geannuleerd', label: 'Geannuleerd', total: 1 },
];

const page = (items = [summary()]) => ({ items, page: 1, pages: 1, total: items.length, counts: COUNTS });

async function mountBookings(
  path = '/app/aanmeldingen',
): Promise<{ wrapper: ReturnType<typeof mount>; router: Router }> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/app/aanmeldingen/:id?', name: 'bookings', component: BookingsView },
      { path: '/app/deelnemers/:id?', component: { template: '<p>Deelnemers</p>' } },
    ],
  });
  await router.push(path);
  await router.isReady();
  const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] }, attachTo: document.body });
  await flushPromises();
  return { wrapper, router };
}

const button = (wrapper: ReturnType<typeof mount>, text: string) =>
  wrapper.findAll('button').find((candidate) => candidate.text().startsWith(text));

describe('BookingsView', () => {
  afterEach(() => {
    vi.resetAllMocks();
    vi.useRealTimers();
    document.body.innerHTML = '';
  });

  it('lists the bookings with their status and passes axe', async () => {
    const cancelled = summary({
      id: crypto.randomUUID(),
      status: 'geannuleerd',
      status_label: 'Geannuleerd',
      person: null,
      trip: null,
    });
    api.listBookings.mockResolvedValue(page([summary(), cancelled]));
    const { wrapper } = await mountBookings();

    expect(api.listBookings).toHaveBeenCalledWith({ status: '', trip: '', search: '', page: 1 });
    expect(wrapper.text()).toContain('Voorbeeld Deelnemer');
    expect(wrapper.text()).toContain('Voorbeeldreis');
    expect(wrapper.text()).toContain('2 aanmeldingen');
    expect(wrapper.text()).toContain('Onbekende deelnemer');
    await expectNoAxeViolations(wrapper);
  });

  it('goes to the last page that still exists when a page is empty', async () => {
    api.listBookings
      .mockResolvedValueOnce({ ...page(), pages: 2, total: 51 })
      .mockResolvedValueOnce({ ...page([]), page: 2 })
      .mockResolvedValueOnce(page());
    const { wrapper } = await mountBookings();
    await wrapper
      .findAll('.list-pagination button')
      .find((button) => button.text().endsWith('2'))
      ?.trigger('click');
    await flushPromises();
    expect(api.listBookings.mock.calls.map(([query]: { page: number }[]) => query?.page)).toEqual([1, 2, 1]);
  });

  it('filters per status and searches after a pause', async () => {
    vi.useFakeTimers();
    api.listBookings.mockResolvedValue(page());
    const { wrapper } = await mountBookings();

    await button(wrapper, 'Geannuleerd')?.trigger('click');
    await flushPromises();
    expect(api.listBookings).toHaveBeenLastCalledWith({ status: 'geannuleerd', trip: '', search: '', page: 1 });

    await wrapper.find('input[type="search"]').setValue('bakker');
    expect(api.listBookings).toHaveBeenCalledTimes(2);
    vi.advanceTimersByTime(300);
    await flushPromises();
    expect(api.listBookings).toHaveBeenLastCalledWith({ status: 'geannuleerd', trip: '', search: 'bakker', page: 1 });
  });

  it('filters on the trip from the address and on a chosen trip', async () => {
    api.listBookings.mockResolvedValue(page());
    api.listBookingTrips.mockResolvedValue([
      { id: 'trip-1', title: 'Voorbeeldreis', code: null, departure_date: '2027-07-01' },
      { id: 'trip-2', title: 'Andere reis', code: null, departure_date: '2027-08-01' },
    ]);
    const { wrapper } = await mountBookings('/app/aanmeldingen?reis=trip-1');
    expect(api.listBookings).toHaveBeenLastCalledWith({ status: '', trip: 'trip-1', search: '', page: 1 });
    expect(wrapper.findAll('option').map((option) => option.text())).toContain(
      `Andere reis · ${formatDate('2027-08-01')}`,
    );

    await wrapper.find('select').setValue('trip-2');
    await flushPromises();
    expect(api.listBookings).toHaveBeenLastCalledWith({ status: '', trip: 'trip-2', search: '', page: 1 });
  });

  it('keeps the list and the filter from the address when the trips cannot be loaded', async () => {
    api.listBookings.mockResolvedValue(page());
    api.listBookingTrips.mockRejectedValue(new Error('weg'));
    const { wrapper } = await mountBookings('/app/aanmeldingen?reis=trip-9');
    expect(wrapper.text()).toContain('Voorbeeld Deelnemer');
    expect(wrapper.findAll('option').map((option) => option.text())).toContain('Gekozen reis');
  });

  it('shows an error with a retry', async () => {
    api.listBookings.mockRejectedValueOnce(new Error('weg')).mockResolvedValue(page([]));
    const { wrapper } = await mountBookings();
    await button(wrapper, 'Opnieuw')?.trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Geen aanmeldingen gevonden');
  });

  it('opens the booking from the list in the side panel', async () => {
    api.listBookings.mockResolvedValue(page());
    api.getBooking.mockResolvedValue(booking());
    const { wrapper, router } = await mountBookings();

    await wrapper.find('tbody tr').trigger('click');
    await flushPromises();
    expect(router.currentRoute.value.path).toBe(`/app/aanmeldingen/${BOOKING_ID}`);
    expect(api.getBooking).toHaveBeenCalledWith(BOOKING_ID);
    expect(wrapper.text()).toContain('Terug naar Aanmeldingen');

    await button(wrapper, 'Terug naar Aanmeldingen')?.trigger('click');
    await flushPromises();
    expect(router.currentRoute.value.path).toBe('/app/aanmeldingen');
  });
});
