import type * as BookingsApi from '@/api/bookings';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter, type Router } from 'vue-router';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import BookingsView from '../BookingsView.vue';
import { BOOKING_ID, booking, summary } from './fixtures';

const api = vi.hoisted(() => ({ listBookings: vi.fn(), getBooking: vi.fn() }));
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
