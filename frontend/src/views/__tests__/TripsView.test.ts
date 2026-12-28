import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter, type Router } from 'vue-router';
import { ApiError, ApiValidationError } from '@/api/errors';
import type { CategorySummary } from '@/api/categories';
import type { TripDetail, TripPage, TripSummary } from '@/api/trips';
import { PhotoListField } from '@/components';
import TripsView from '../trips/TripsView.vue';

const listTrips = vi.hoisted(() => vi.fn());
const getTrip = vi.hoisted(() => vi.fn());
const createTrip = vi.hoisted(() => vi.fn());
const updateTrip = vi.hoisted(() => vi.fn());
const deleteTrip = vi.hoisted(() => vi.fn());
const copyTrip = vi.hoisted(() => vi.fn());
const setTripPhoto = vi.hoisted(() => vi.fn());
const setTripGallery = vi.hoisted(() => vi.fn());
const listGuides = vi.hoisted(() => vi.fn());
const listCategories = vi.hoisted(() => vi.fn());
const showToast = vi.hoisted(() => vi.fn());
vi.mock('@/api/trips', async (original) => ({
  ...(await original<object>()),
  listTrips,
  getTrip,
  createTrip,
  updateTrip,
  deleteTrip,
  copyTrip,
  setTripPhoto,
  setTripGallery,
}));
vi.mock('@/api/guides', async (original) => ({ ...(await original<object>()), listGuides }));
vi.mock('@/api/categories', async (original) => ({ ...(await original<object>()), listCategories }));
vi.mock('@/components/toast', async (original) => ({ ...(await original<object>()), showToast }));

const IJSLAND = '5b0e1c4d-2a3f-4b6c-9d8e-7f6a5b4c3d01';
const COPY = '5b0e1c4d-2a3f-4b6c-9d8e-7f6a5b4c3d02';
const MARTIJN = '7a1c2a9e-1d3b-4c55-8e0a-9b7d3e2f1a01';
const KAMP = '3c2b1a00-1d3b-4c55-8e0a-9b7d3e2f1a01';
const PHOTO = { id: 'm1', title: 'Gletsjer', alt_text: 'IJs', thumbnail_url: '/api-media/m1-400.webp' };

function summary(overrides: Partial<TripSummary> = {}): TripSummary {
  return {
    id: IJSLAND,
    slug: 'ijsland-2027',
    title: 'IJsland',
    trip_code: 'IJS27',
    departure_date: '2027-07-10',
    price_cents: 189500,
    capacity: 15,
    booked: 3,
    fully_booked: false,
    full: false,
    published: true,
    guide: { id: MARTIJN, name: 'Martijn Jansen' },
    ...overrides,
  };
}

function detail(overrides: Partial<TripDetail> = {}): TripDetail {
  return {
    ...summary(),
    tagline: 'Vuur en ijs',
    summary: '',
    body_html: '',
    duration_label: '15 dagen',
    duration_days: 15,
    old_price_cents: null,
    offer_until: null,
    extra_costs_cents: null,
    deposit_cents: 25000,
    price_note: '',
    status_label: '',
    guaranteed: false,
    is_new: false,
    categories: [{ id: KAMP, name: 'Kamperen', kind: 'type' }],
    hero: PHOTO,
    card: null,
    gallery_title: '',
    gallery_subtitle: '',
    gallery: [],
    updated_at: '2026-12-12T09:00:00+00:00',
    ...overrides,
  };
}

function page(items: TripSummary[]): TripPage {
  return { items, page: 1, pages: 1, total: items.length, counts: { komend: 1, voorbij: 4, concept: 2, alle: 5 } };
}

const category: CategorySummary = {
  id: KAMP,
  slug: 'kamperen',
  name: 'Kamperen',
  kind: 'type',
  iso_code: null,
  sort_order: 0,
  show_on_home: true,
  photo_count: 0,
};

async function mountAt(path: string): Promise<{ wrapper: ReturnType<typeof mount>; router: Router }> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/app/reizen/:id?', name: 'trips', component: TripsView }],
  });
  await router.push(path);
  await router.isReady();
  const wrapper = mount(TripsView, { global: { plugins: [router] }, attachTo: document.body });
  await flushPromises();
  return { wrapper, router };
}

const button = (wrapper: ReturnType<typeof mount>, text: string, scope = 'button') => {
  const found = wrapper.findAll(scope).find((candidate) => candidate.text().trim() === text);
  if (!found) throw new Error(`no button ${text}`);
  return found;
};

const field = (wrapper: ReturnType<typeof mount>, label: string) => {
  const found = wrapper.findAll('#trip-form .form-field').find((candidate) => candidate.text().startsWith(label));
  if (!found) throw new Error(`no field ${label}`);
  return found;
};

const checkbox = (wrapper: ReturnType<typeof mount>, label: string) => {
  const found = wrapper.findAll('#trip-form .checkbox-input').find((candidate) => candidate.text().startsWith(label));
  if (!found) throw new Error(`no checkbox ${label}`);
  return found.find('input');
};

describe('TripsView', () => {
  beforeEach(() => {
    listTrips.mockResolvedValue(
      page([summary(), summary({ id: COPY, title: 'Lapland', published: false, guide: null })]),
    );
    getTrip.mockResolvedValue(detail());
    listGuides.mockResolvedValue([
      {
        id: MARTIJN,
        slug: 'martijn',
        name: 'Martijn',
        surname: 'Jansen',
        published: true,
        sort_order: 1,
        portrait: null,
      },
    ]);
    listCategories.mockResolvedValue([category]);
  });
  afterEach(() => {
    vi.clearAllMocks();
    document.body.innerHTML = '';
  });

  it('lists upcoming trips and switches the status filter', async () => {
    const { wrapper } = await mountAt('/app/reizen');
    expect(listTrips).toHaveBeenLastCalledWith({ search: '', status: 'komend', page: 1 });
    expect(wrapper.text()).toContain('IJsland');
    expect(wrapper.text()).toContain('IJS27');
    expect(wrapper.text()).toContain('Offline');
    expect(wrapper.text()).toContain('Voorbij');

    await wrapper
      .findAll('.filter-chips button')
      .find((chip) => chip.text().startsWith('Voorbij'))
      ?.trigger('click');
    await flushPromises();
    expect(listTrips).toHaveBeenLastCalledWith({ search: '', status: 'voorbij', page: 1 });
  });

  it('shows a full trip that is offline as offline', async () => {
    listTrips.mockResolvedValueOnce(page([summary({ published: false, fully_booked: true })]));
    const { wrapper } = await mountAt('/app/reizen');
    expect(wrapper.find('.status-badge').text()).toBe('Offline');
  });

  it('ignores a gallery change while a photo change is still saving', async () => {
    let finish: (trip: TripDetail) => void = () => undefined;
    setTripPhoto.mockReturnValueOnce(new Promise<TripDetail>((resolve) => (finish = resolve)));
    getTrip.mockResolvedValue(detail({ gallery: [PHOTO, { ...PHOTO, id: 'm2', title: 'Meer' }] }));
    const { wrapper } = await mountAt(`/app/reizen/${IJSLAND}`);

    await button(wrapper, 'Geen foto').trigger('click');
    await button(wrapper, 'Gletsjer weghalen').trigger('click');
    expect(setTripGallery).not.toHaveBeenCalled();
    finish(detail({ hero: null }));
    await flushPromises();
    expect(setTripPhoto).toHaveBeenCalledTimes(1);
  });

  it('drops a gallery change that arrives while a photo change is still saving', async () => {
    let finish: (trip: TripDetail) => void = () => undefined;
    setTripPhoto.mockReturnValueOnce(new Promise<TripDetail>((resolve) => (finish = resolve)));
    const { wrapper } = await mountAt(`/app/reizen/${IJSLAND}`);

    await button(wrapper, 'Geen foto').trigger('click');
    // The button is disabled while busy; emit the change directly, so the guard in TripPhotos itself is tested.
    wrapper.findComponent(PhotoListField).vm.$emit('change', ['m2']);
    await flushPromises();
    expect(setTripGallery).not.toHaveBeenCalled();

    finish(detail({ hero: null }));
    await flushPromises();
    setTripGallery.mockResolvedValueOnce(detail({ hero: null }));
    wrapper.findComponent(PhotoListField).vm.$emit('change', ['m2']);
    await flushPromises();
    expect(setTripGallery).toHaveBeenCalledWith(IJSLAND, ['m2'], '2026-12-12T09:00:00+00:00');
  });

  it('shows an error with a retry when the list fails', async () => {
    listTrips.mockRejectedValueOnce(new ApiError(500, 'Kapot'));
    const { wrapper } = await mountAt('/app/reizen');
    await button(wrapper, 'Opnieuw proberen').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('IJsland');
  });

  it('creates a trip from a title and a departure date and opens it', async () => {
    createTrip.mockResolvedValueOnce(detail({ id: COPY, title: 'Lapland' }));
    const { wrapper, router } = await mountAt('/app/reizen');
    await button(wrapper, 'Nieuwe reis').trigger('click');
    await flushPromises();
    expect(wrapper.text()).not.toContain('Reisleider');

    await field(wrapper, 'Titel').find('input').setValue(' Lapland ');
    await field(wrapper, 'Vertrekdatum').find('input').setValue('2027-02-01');
    await wrapper.find('#trip-form').trigger('submit');
    await flushPromises();
    expect(createTrip).toHaveBeenCalledWith({ title: 'Lapland', departure_date: '2027-02-01', slug: '' });
    expect(router.currentRoute.value.path).toBe(`/app/reizen/${COPY}`);
    expect(showToast).toHaveBeenCalledWith('Reis aangemaakt.');
  });

  it('saves only the changed fields and shows field errors', async () => {
    updateTrip.mockRejectedValueOnce(
      new ApiValidationError('Ongeldig', { guide_id: ['Kies een reisleider voor een reis die online staat.'] }),
    );
    updateTrip.mockResolvedValueOnce(detail({ title: 'IJsland zomer', capacity: 12 }));
    const { wrapper } = await mountAt(`/app/reizen/${IJSLAND}`);
    expect(wrapper.text()).toContain('/reis/ijsland-2027/');

    await field(wrapper, 'Reisleider').find('select').setValue('');
    await wrapper.find('#trip-form').trigger('submit');
    await flushPromises();
    expect(updateTrip).toHaveBeenLastCalledWith(IJSLAND, { guide_id: null }, '2026-12-12T09:00:00+00:00');
    expect(wrapper.text()).toContain('Kies een reisleider voor een reis die online staat.');

    await field(wrapper, 'Reisleider').find('select').setValue(MARTIJN);
    await field(wrapper, 'Titel').find('input').setValue('IJsland zomer');
    await field(wrapper, 'Plaatsen').find('input').setValue('12');
    await checkbox(wrapper, 'Nieuw').setValue(true);
    await wrapper.find('#trip-form').trigger('submit');
    await flushPromises();
    expect(updateTrip).toHaveBeenLastCalledWith(
      IJSLAND,
      { title: 'IJsland zomer', capacity: 12, is_new: true },
      '2026-12-12T09:00:00+00:00',
    );
    expect(showToast).toHaveBeenCalledWith('Reis opgeslagen.');
  });

  it('does not save an amount that cannot be read and says which one', async () => {
    updateTrip.mockResolvedValueOnce(detail({ price_cents: 179900 }));
    const { wrapper } = await mountAt(`/app/reizen/${IJSLAND}`);
    const price = field(wrapper, 'Prijs').find('input');
    await price.setValue('duizend');
    await price.trigger('blur');
    await wrapper.find('#trip-form').trigger('submit');
    await flushPromises();
    expect(updateTrip).not.toHaveBeenCalled();
    expect(wrapper.text()).toContain('Niet opgeslagen: verbeter eerst Prijs.');

    await price.setValue('1.799,-');
    await price.trigger('blur');
    await wrapper.find('#trip-form').trigger('submit');
    await flushPromises();
    expect(updateTrip).toHaveBeenLastCalledWith(IJSLAND, { price_cents: 179900 }, '2026-12-12T09:00:00+00:00');
  });

  it('shows how full a trip is and calls a trip without places left fully booked', async () => {
    listTrips.mockResolvedValue(page([summary({ booked: 15, full: true })]));
    getTrip.mockResolvedValue(detail({ booked: 15, full: true }));
    const { wrapper } = await mountAt('/app/reizen');
    expect(wrapper.text()).toContain('15 van 15');
    expect(wrapper.text()).toContain('Volgeboekt');
    const panel = await mountAt(`/app/reizen/${IJSLAND}`);
    expect(panel.wrapper.find('.trip-panel__places').text()).toContain('15 van 15 plaatsen bezet');
  });

  it('keeps typed text and does not write back other texts after a photo change', async () => {
    setTripPhoto.mockResolvedValueOnce(detail({ hero: null, tagline: 'Door een ander gewijzigd' }));
    updateTrip.mockResolvedValueOnce(detail({ title: 'Nieuwe titel' }));
    const { wrapper } = await mountAt(`/app/reizen/${IJSLAND}`);
    await field(wrapper, 'Titel').find('input').setValue('Nieuwe titel');

    await wrapper
      .findAll('.photo-field')[0]
      ?.findAll('button')
      .find((candidate) => candidate.text() === 'Geen foto')
      ?.trigger('click');
    await flushPromises();
    expect(setTripPhoto).toHaveBeenCalledWith(IJSLAND, 'kop', null, '2026-12-12T09:00:00+00:00');
    expect(field(wrapper, 'Titel').find('input').element.value).toBe('Nieuwe titel');

    await wrapper.find('#trip-form').trigger('submit');
    await flushPromises();
    expect(updateTrip).toHaveBeenLastCalledWith(IJSLAND, { title: 'Nieuwe titel' }, '2026-12-12T09:00:00+00:00');
  });

  it('copies a trip to a new departure date and opens the copy', async () => {
    copyTrip.mockRejectedValueOnce(
      new ApiValidationError('Ongeldig', { departure_date: ['Vul een geldige vertrekdatum in.'] }),
    );
    copyTrip.mockResolvedValueOnce(detail({ id: COPY, slug: 'ijsland-2028', published: false }));
    const { wrapper, router } = await mountAt(`/app/reizen/${IJSLAND}`);
    await button(wrapper, 'Kopiëren').trigger('click');
    await flushPromises();

    const confirm = () => button(wrapper, 'Kopiëren', 'dialog[open] button');
    await confirm().trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Vul een geldige vertrekdatum in.');

    await button(wrapper, 'Annuleren', 'dialog[open] button').trigger('click');
    await button(wrapper, 'Kopiëren').trigger('click');
    await flushPromises();
    expect(wrapper.text()).not.toContain('Vul een geldige vertrekdatum in.');

    await wrapper.find('dialog[open] input[type="date"]').setValue('2028-07-08');
    await confirm().trigger('click');
    await flushPromises();
    expect(copyTrip).toHaveBeenLastCalledWith(IJSLAND, '2028-07-08');
    expect(router.currentRoute.value.path).toBe(`/app/reizen/${COPY}`);
    expect(showToast).toHaveBeenCalledWith('Reis gekopieerd. De kopie staat offline.');
  });

  it('deletes a trip after confirmation and shows a refusal', async () => {
    deleteTrip.mockRejectedValueOnce(new ApiError(409, 'Deze reis heeft aanmeldingen.'));
    deleteTrip.mockResolvedValueOnce(undefined);
    const { wrapper, router } = await mountAt(`/app/reizen/${IJSLAND}`);
    await button(wrapper, 'Verwijderen').trigger('click');
    await button(wrapper, 'Verwijderen', 'dialog[open] button').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Deze reis heeft aanmeldingen.');

    await button(wrapper, 'Verwijderen').trigger('click');
    await button(wrapper, 'Verwijderen', 'dialog[open] button').trigger('click');
    await flushPromises();
    expect(deleteTrip).toHaveBeenCalledWith(IJSLAND);
    expect(router.currentRoute.value.path).toBe('/app/reizen');
    expect(showToast).toHaveBeenCalledWith('Reis verwijderd.');
  });

  it('shows an error in the panel when a trip cannot be loaded', async () => {
    getTrip.mockRejectedValueOnce(new ApiError(404, 'Niet gevonden'));
    const { wrapper } = await mountAt(`/app/reizen/${IJSLAND}`);
    expect(wrapper.text()).toContain('Niet gevonden');
    await button(wrapper, 'Opnieuw proberen').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('/reis/ijsland-2027/');
  });
});
