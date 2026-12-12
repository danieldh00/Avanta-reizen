import type * as BookingsApi from '@/api/bookings';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';
import { createMemoryHistory, createRouter } from 'vue-router';
import { ApiError, ApiValidationError } from '@/api/errors';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import BookingCreatePanel from '../BookingCreatePanel.vue';
import BookingsView from '../BookingsView.vue';
import { booking, summary } from './fixtures';

const api = vi.hoisted(() => ({
  listBookings: vi.fn(),
  getBooking: vi.fn(),
  listBookableTrips: vi.fn(),
  createBooking: vi.fn(),
}));
vi.mock('@/api/bookings', async (original) => ({ ...(await original<typeof BookingsApi>()), ...api }));
const session = vi.hoisted((): { user: unknown } => ({ user: null }));
vi.mock('@/session', () => ({ useSession: () => ({ user: session.user }) }));

const OFFICE = {
  id: crypto.randomUUID(),
  name: 'Kantoor',
  email: 'kantoor@example.com',
  role: 'kantoor',
  role_label: 'Kantoor',
  permissions: ['aanmeldingen', 'deelnemers', 'deelnemers.wijzigen', 'gegevens.identiteit', 'gegevens.gezondheid'],
  trip_scoped: false,
  two_factor_enabled: false,
  two_factor_required: false,
};

const TRIPS = [
  {
    id: crypto.randomUUID(),
    title: 'Noorwegen',
    code: 'NO27',
    departure_date: '2027-07-01',
    booked: 3,
    places_left: 12,
    full: false,
  },
  {
    id: crypto.randomUUID(),
    title: 'Schotland',
    code: null,
    departure_date: '2027-08-01',
    booked: 2,
    places_left: 0,
    full: true,
  },
];

function mountPanel(): VueWrapper {
  return mount(BookingCreatePanel, { attachTo: document.body });
}

const field = (wrapper: VueWrapper, label: string) =>
  wrapper.findAll('label').find((candidate) => candidate.text().startsWith(label));

describe('BookingCreatePanel', () => {
  afterEach(() => {
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('shows the departures with the places left and passes axe', async () => {
    session.user = ref(OFFICE);
    api.listBookableTrips.mockResolvedValue(TRIPS);
    const wrapper = mountPanel();
    await flushPromises();

    expect(wrapper.text()).toContain('Noorwegen · 1 jul 2027 (12 vrij)');
    expect(wrapper.text()).toContain('Schotland · 1 aug 2027 (vol)');
    expect(wrapper.text()).not.toContain('Kerkgenootschap');
    expect(wrapper.text()).not.toContain('Ouder of voogd (deelnemer onder 16)');
    await expectNoAxeViolations(wrapper);

    await wrapper.find('select').setValue(TRIPS[1]?.id);
    expect(wrapper.text()).toContain('Dit vertrek is vol');
  });

  it('asks for a parent or guardian under 16 and the church only with its right', async () => {
    session.user = ref({ ...OFFICE, permissions: [...OFFICE.permissions, 'gegevens.religie'] });
    api.listBookableTrips.mockResolvedValue(TRIPS);
    const wrapper = mountPanel();
    await flushPromises();
    expect(wrapper.text()).toContain('Kerkgenootschap');

    const year = new Date().getFullYear();
    const birth = wrapper.findAll('input[type="date"]')[0];
    await birth?.setValue(`${String(year - 10)}-01-01`);
    expect(wrapper.text()).toContain('Ouder of voogd (deelnemer onder 16)');
    await birth?.setValue(`${String(year - 30)}-01-01`);
    expect(wrapper.text()).not.toContain('Ouder of voogd (deelnemer onder 16)');
    await birth?.setValue('');
    expect(wrapper.text()).not.toContain('Ouder of voogd (deelnemer onder 16)');
  });

  it('sends the booking with yes and no as booleans and reports the result', async () => {
    session.user = ref(OFFICE);
    api.listBookableTrips.mockResolvedValue(TRIPS);
    api.createBooking.mockResolvedValue(booking());
    const wrapper = mountPanel();
    await flushPromises();

    await wrapper.find('select').setValue(TRIPS[0]?.id);
    await wrapper.find('input[type="email"]').setValue('anne@example.com');
    await field(wrapper, 'De deelnemer gaat akkoord')?.find('input').setValue(true);
    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(api.createBooking).toHaveBeenCalledWith(
      expect.objectContaining({ trip_id: TRIPS[0]?.id, email: 'anne@example.com', consent: true, source: 'telefoon' }),
    );
    expect(wrapper.emitted('saved')).toHaveLength(1);
  });

  it('shows field errors next to the fields and a refusal at the top', async () => {
    session.user = ref(OFFICE);
    api.listBookableTrips.mockResolvedValue(TRIPS);
    api.createBooking
      .mockRejectedValueOnce(
        new ApiValidationError('Controleer de velden.', {
          last_name: ['Vul de achternaam in.'],
          birth_date: ['Vul de geboortedatum in.'],
        }),
      )
      .mockRejectedValueOnce(new ApiError(409, 'Deze reis is volgeboekt.'));
    const wrapper = mountPanel();
    await flushPromises();

    await wrapper.find('form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('Vul de achternaam in.');
    expect(wrapper.text()).toContain('Vul de geboortedatum in.');

    await wrapper.find('form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('Deze reis is volgeboekt.');
    expect(wrapper.emitted('saved')).toBeUndefined();
  });

  it('shows an error when the departures cannot be loaded', async () => {
    session.user = ref(OFFICE);
    api.listBookableTrips.mockRejectedValueOnce(new ApiError(500, 'Kapot')).mockResolvedValueOnce([]);
    const wrapper = mountPanel();
    await flushPromises();
    expect(wrapper.text()).toContain('Kapot');

    await wrapper
      .findAll('button')
      .find((candidate) => candidate.text().includes('Opnieuw'))
      ?.trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Er zijn geen vertrekken vanaf vandaag.');
  });
});

describe('BookingsView with entering', () => {
  afterEach(() => {
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  async function mountView(path: string) {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [{ path: '/app/aanmeldingen/:id?', component: BookingsView }],
    });
    await router.push(path);
    await router.isReady();
    const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] }, attachTo: document.body });
    await flushPromises();
    return { wrapper, router };
  }

  it('opens the form for office and shows the new booking afterwards', async () => {
    session.user = ref(OFFICE);
    api.listBookings.mockResolvedValue({ items: [summary()], page: 1, pages: 1, total: 1, counts: [] });
    api.listBookableTrips.mockResolvedValue(TRIPS);
    api.getBooking.mockResolvedValue(booking());
    const { wrapper, router } = await mountView('/app/aanmeldingen');

    await wrapper
      .findAll('button')
      .find((candidate) => candidate.text() === 'Aanmelding invoeren')
      ?.trigger('click');
    await flushPromises();
    expect(router.currentRoute.value.path).toBe('/app/aanmeldingen/nieuw');
    expect(wrapper.find('form').exists()).toBe(true);

    wrapper.findComponent(BookingCreatePanel).vm.$emit('saved', booking());
    await flushPromises();
    expect(router.currentRoute.value.path).toBe(`/app/aanmeldingen/${booking().id}`);
    expect(api.listBookings).toHaveBeenCalledTimes(2);
  });

  it('hides entering for a trip leader', async () => {
    session.user = ref({ ...OFFICE, role: 'reisleider', trip_scoped: true });
    api.listBookings.mockResolvedValue({ items: [], page: 1, pages: 1, total: 0, counts: [] });
    const { wrapper } = await mountView('/app/aanmeldingen/nieuw');

    expect(wrapper.text()).not.toContain('Aanmelding invoeren');
    expect(api.listBookableTrips).not.toHaveBeenCalled();
  });
});
