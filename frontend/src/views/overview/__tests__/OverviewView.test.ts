import type * as OverviewApi from '@/api/overview';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import OverviewView from '../OverviewView.vue';

const api = vi.hoisted(() => ({ getOverview: vi.fn() }));
vi.mock('@/api/overview', async (original) => ({ ...(await original<typeof OverviewApi>()), ...api }));

const TRIP_ID = '01a26938-0000-7000-8000-000000000002';
const BASE = { todo: [], departures: null, activity: null, guide: null, failed: [] };

async function mountView(): Promise<ReturnType<typeof mount>> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:p(.*)*', component: { template: '<i />' } }],
  });
  const wrapper = mount(OverviewView, { global: { plugins: [router] } });
  await flushPromises();
  return wrapper;
}

describe('OverviewView', () => {
  afterEach(() => {
    vi.resetAllMocks();
  });

  it('shows tiles with a question mark for a count that failed and the departures with the places taken', async () => {
    api.getOverview.mockResolvedValue({
      ...BASE,
      todo: [
        { key: 'new-bookings', label: 'Nieuwe aanmeldingen', href: '/app/aanmeldingen', count: 3, at_least: false },
        { key: 'late', label: 'Te late betalingen', href: '/app/betalingen', count: null, at_least: false },
        { key: 'many', label: 'Veel', href: '/app/x', count: 500, at_least: true },
      ],
      departures: [
        {
          id: TRIP_ID,
          title: 'Noorwegen',
          code: 'NO27',
          departure_date: '2027-07-01',
          capacity: 15,
          fully_booked: true,
          published: false,
          booked: 15,
        },
      ],
      activity: [],
      failed: ['todo.late'],
    });
    const wrapper = await mountView();

    expect(wrapper.text()).toContain('Nieuwe aanmeldingen');
    expect(wrapper.findAll('.overview__count').map((count) => count.text())).toEqual(['3', '?', '500+']);
    expect(wrapper.text()).toContain('Noorwegen (NO27)');
    expect(wrapper.text()).toContain('15 van 15');
    expect(wrapper.text()).toContain('Volgeboekt');
    expect(wrapper.text()).toContain('Concept');
    expect(wrapper.text()).toContain('Nog geen wijzigingen aan aanmeldingen.');
  });

  it('tells the user when a part failed on the server', async () => {
    api.getOverview.mockResolvedValue({ ...BASE, failed: ['departures'] });
    const wrapper = await mountView();

    expect(wrapper.text()).toContain('Dit onderdeel kon niet worden geladen');
  });

  it('shows a trip leader their own departures and the window', async () => {
    api.getOverview.mockResolvedValue({
      ...BASE,
      guide: {
        guide_name: 'Jan',
        window: 'vanaf 14 dagen vóór vertrek tot en met de terugkomstdag',
        trips: [
          {
            id: TRIP_ID,
            title: 'Noorwegen',
            code: null,
            departure_date: '2027-07-01',
            return_date: '2027-07-08',
            opens_on: '2027-06-17',
            closes_on: '2027-07-08',
            in_window: true,
            departs_soon: true,
            participant_count: 12,
          },
        ],
      },
    });
    const wrapper = await mountView();

    expect(wrapper.text()).toContain('Mijn vertrekken');
    expect(wrapper.text()).toContain('Open');
    expect(wrapper.text()).toContain('vanaf 14 dagen vóór vertrek');
    expect(wrapper.find('a[href="/app/deelnemerslijsten"]').exists()).toBe(true);
  });

  it('explains a trip leader without a profile', async () => {
    api.getOverview.mockResolvedValue({ ...BASE, guide: { guide_name: null, window: '', trips: [] } });
    const wrapper = await mountView();

    expect(wrapper.text()).toContain('reisleidersprofiel');
  });

  it('says there is nothing to show for a role without parts', async () => {
    api.getOverview.mockResolvedValue(BASE);
    const wrapper = await mountView();

    expect(wrapper.text()).toContain('niets te tonen');
  });
});
