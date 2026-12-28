import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter, type Router } from 'vue-router';
import { ApiError, ApiValidationError } from '@/api/errors';
import type { GuideDetail, GuideSummary } from '@/api/guides';
import type { MediaSummary } from '@/api/media';
import GuidesView from '../guides/GuidesView.vue';

const listGuides = vi.hoisted(() => vi.fn());
const getGuide = vi.hoisted(() => vi.fn());
const createGuide = vi.hoisted(() => vi.fn());
const updateGuide = vi.hoisted(() => vi.fn());
const deleteGuide = vi.hoisted(() => vi.fn());
const setGuidePhoto = vi.hoisted(() => vi.fn());
const setGuideGallery = vi.hoisted(() => vi.fn());
const listMedia = vi.hoisted(() => vi.fn());
const showToast = vi.hoisted(() => vi.fn());
vi.mock('@/api/guides', async (original) => ({
  ...(await original<object>()),
  listGuides,
  getGuide,
  createGuide,
  updateGuide,
  deleteGuide,
  setGuidePhoto,
  setGuideGallery,
}));
vi.mock('@/api/media', async (original) => ({ ...(await original<object>()), listMedia }));
vi.mock('@/components/toast', async (original) => ({ ...(await original<object>()), showToast }));

const MARTIJN = '7a1c2a9e-1d3b-4c55-8e0a-9b7d3e2f1a01';
const ANNA = '7a1c2a9e-1d3b-4c55-8e0a-9b7d3e2f1a02';
const PHOTO = { id: 'm1', title: 'Kampvuur', alt_text: 'Vuur', thumbnail_url: '/api-media/m1-400.webp' };

function summary(overrides: Partial<GuideSummary> = {}): GuideSummary {
  return {
    id: MARTIJN,
    slug: 'martijn',
    name: 'Martijn',
    surname: 'Jansen',
    published: true,
    sort_order: 1,
    portrait: PHOTO,
    ...overrides,
  };
}

function detail(overrides: Partial<GuideDetail> = {}): GuideDetail {
  return {
    ...summary(),
    city: 'Zwolle',
    since: '2015',
    quote: '',
    intro: '',
    body_html: '',
    header: null,
    gallery_title: '',
    gallery_subtitle: '',
    gallery: [],
    updated_at: '2026-12-12T09:00:00+00:00',
    ...overrides,
  };
}

function libraryPhoto(id: string, title: string): MediaSummary {
  return {
    id,
    status: 'ready',
    failure_reason: '',
    title,
    alt_text: title,
    width: 1600,
    height: 1200,
    thumbnail_url: `/api-media/${id}-400.webp`,
    created_at: '2026-12-12T09:00:00+00:00',
  };
}

async function mountAt(path: string): Promise<{ wrapper: ReturnType<typeof mount>; router: Router }> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/app/reisleiders/:id?', name: 'guides', component: GuidesView }],
  });
  await router.push(path);
  await router.isReady();
  const wrapper = mount(GuidesView, { global: { plugins: [router] }, attachTo: document.body });
  await flushPromises();
  return { wrapper, router };
}

const button = (wrapper: ReturnType<typeof mount>, text: string) => {
  const found = wrapper.findAll('button').find((candidate) => candidate.text().trim() === text);
  if (!found) throw new Error(`no button ${text}`);
  return found;
};

describe('GuidesView', () => {
  beforeEach(() => {
    listGuides.mockResolvedValue([
      summary(),
      summary({ id: ANNA, name: 'Anna', surname: '', slug: 'anna', published: false, portrait: null }),
    ]);
    getGuide.mockResolvedValue(detail());
    listMedia.mockResolvedValue({
      items: [libraryPhoto('m1', 'Kampvuur'), libraryPhoto('m2', 'Meer')],
      page: 1,
      pages: 1,
      total: 3,
    });
  });
  afterEach(() => {
    vi.clearAllMocks();
    document.body.innerHTML = '';
  });

  it('lists the guides with status and searches on the full name', async () => {
    const { wrapper } = await mountAt('/app/reisleiders');
    expect(wrapper.text()).toContain('Martijn Jansen');
    expect(wrapper.text()).toContain('Offline');
    expect(wrapper.text()).toContain('2 van 2');

    await wrapper.find('input[type="search"]').setValue('jans');
    expect(wrapper.text()).not.toContain('Anna');
    expect(wrapper.text()).toContain('1 van 2');
  });

  it('shows an error with a retry when the list fails', async () => {
    listGuides.mockRejectedValueOnce(new ApiError(500, 'Kapot'));
    const { wrapper } = await mountAt('/app/reisleiders');
    await button(wrapper, 'Opnieuw proberen').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Martijn Jansen');
  });

  it('creates a guide from a first name and opens it', async () => {
    createGuide.mockResolvedValueOnce(detail({ id: ANNA, name: 'Anna', slug: 'anna' }));
    const { wrapper, router } = await mountAt('/app/reisleiders');
    await button(wrapper, 'Nieuwe reisleider').trigger('click');
    await flushPromises();
    expect(wrapper.text()).not.toContain('Achternaam');

    const inputs = wrapper.findAll('#guide-form input');
    await inputs[0]?.setValue(' Anna ');
    await wrapper.find('#guide-form').trigger('submit');
    await flushPromises();
    expect(createGuide).toHaveBeenCalledWith({ name: 'Anna', slug: '' });
    expect(router.currentRoute.value.path).toBe(`/app/reisleiders/${ANNA}`);
    expect(showToast).toHaveBeenCalledWith('Reisleider aangemaakt.');
  });

  it('saves only the changed fields and shows field errors', async () => {
    updateGuide.mockRejectedValueOnce(new ApiValidationError('Ongeldig', { since: ['Vul een jaartal in.'] }));
    updateGuide.mockResolvedValueOnce(detail({ since: '2016', published: false, sort_order: 4 }));
    const { wrapper } = await mountAt(`/app/reisleiders/${MARTIJN}`);
    expect(wrapper.text()).toContain('/reisleider/martijn/');

    await wrapper.find('#guide-form').trigger('submit');
    await flushPromises();
    expect(updateGuide).not.toHaveBeenCalled();

    const field = (label: string) => {
      const found = wrapper.findAll('.form-field').find((candidate) => candidate.text().startsWith(label));
      if (!found) throw new Error(`no field ${label}`);
      return found.find('input');
    };
    await field('Reisleider sinds').setValue('15');
    await wrapper.find('#guide-form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('Vul een jaartal in.');

    await field('Reisleider sinds').setValue('2016');
    await field('Volgorde').setValue('4');
    await wrapper.find('#guide-form input[type="checkbox"]').setValue(false);
    await wrapper.find('#guide-form').trigger('submit');
    await flushPromises();
    expect(updateGuide).toHaveBeenLastCalledWith(
      MARTIJN,
      { since: '2016', published: false, sort_order: 4 },
      '2026-12-12T09:00:00+00:00',
    );
    expect(showToast).toHaveBeenCalledWith('Reisleider opgeslagen.');
  });

  it('sets and removes the portrait and the second photo', async () => {
    setGuidePhoto.mockResolvedValueOnce(detail({ header: PHOTO }));
    setGuidePhoto.mockRejectedValueOnce(
      new ApiValidationError('Ongeldig', { media_id: ['Kies een foto die klaar is.'] }),
    );
    const { wrapper } = await mountAt(`/app/reisleiders/${MARTIJN}`);

    const fields = wrapper.findAll('.photo-field');
    const second = fields[1];
    if (!second) throw new Error('no second photo field');
    await second
      .findAll('button')
      .find((candidate) => candidate.text().includes('Foto kiezen'))
      ?.trigger('click');
    await flushPromises();
    const tiles = second.findAll('.photo-grid__tile');
    expect(tiles).toHaveLength(2);
    await tiles[0]?.trigger('click');
    await second
      .findAll('dialog button')
      .find((candidate) => candidate.text() === 'Kiezen')
      ?.trigger('click');
    await flushPromises();
    expect(setGuidePhoto).toHaveBeenCalledWith(MARTIJN, 'kopfoto', 'm1', '2026-12-12T09:00:00+00:00');

    await wrapper
      .findAll('.photo-field')[0]
      ?.findAll('button')
      .find((b) => b.text() === 'Geen foto')
      ?.trigger('click');
    await flushPromises();
    expect(setGuidePhoto).toHaveBeenLastCalledWith(MARTIJN, 'portret', null, '2026-12-12T09:00:00+00:00');
    expect(wrapper.findAll('.photo-field')[0]?.text()).toContain('Kies een foto die klaar is.');
    expect(wrapper.findAll('.photo-field')[1]?.text()).not.toContain('Kies een foto die klaar is.');
  });

  it('keeps unsaved text when a photo changes', async () => {
    setGuidePhoto.mockResolvedValueOnce(detail({ portrait: null }));
    const { wrapper } = await mountAt(`/app/reisleiders/${MARTIJN}`);
    const quote = wrapper.findAll('.form-field').find((candidate) => candidate.text().startsWith('Citaat'));
    await quote?.find('input').setValue('Nog niet opgeslagen');

    await wrapper
      .findAll('.photo-field')[0]
      ?.findAll('button')
      .find((b) => b.text() === 'Geen foto')
      ?.trigger('click');
    await flushPromises();
    expect(setGuidePhoto).toHaveBeenCalledWith(MARTIJN, 'portret', null, '2026-12-12T09:00:00+00:00');
    expect(quote?.find('input').element.value).toBe('Nog niet opgeslagen');
    expect(wrapper.findAll('.photo-field')[0]?.text()).toContain('Nog geen foto.');
  });

  it('does not write back a text someone else changed before a photo change', async () => {
    setGuidePhoto.mockResolvedValueOnce(detail({ portrait: null, city: 'Kampen' }));
    updateGuide.mockResolvedValueOnce(detail({ portrait: null, city: 'Kampen', quote: 'Eigen tekst' }));
    const { wrapper } = await mountAt(`/app/reisleiders/${MARTIJN}`);
    const quote = wrapper.findAll('.form-field').find((candidate) => candidate.text().startsWith('Citaat'));
    await quote?.find('input').setValue('Eigen tekst');

    await wrapper
      .findAll('.photo-field')[0]
      ?.findAll('button')
      .find((b) => b.text() === 'Geen foto')
      ?.trigger('click');
    await flushPromises();
    await wrapper.find('#guide-form').trigger('submit');
    await flushPromises();
    expect(updateGuide).toHaveBeenLastCalledWith(MARTIJN, { quote: 'Eigen tekst' }, '2026-12-12T09:00:00+00:00');
  });

  it('changes the gallery and shows why it was refused', async () => {
    getGuide.mockResolvedValue(detail({ gallery: [PHOTO, { ...PHOTO, id: 'm2', title: 'Meer' }] }));
    setGuideGallery.mockResolvedValueOnce(detail({ gallery: [{ ...PHOTO, id: 'm2', title: 'Meer' }, PHOTO] }));
    setGuideGallery.mockRejectedValueOnce(new ApiValidationError('Ongeldig', { media_ids: ['Te veel foto’s.'] }));
    const { wrapper } = await mountAt(`/app/reisleiders/${MARTIJN}`);

    await button(wrapper, 'Meer eerder').trigger('click');
    await flushPromises();
    expect(setGuideGallery).toHaveBeenCalledWith(MARTIJN, ['m2', 'm1'], '2026-12-12T09:00:00+00:00');
    expect(wrapper.findAll('.photo-list-field__name').map((name) => name.text())).toEqual(['Meer', 'Kampvuur']);

    await button(wrapper, 'Kampvuur weghalen').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Te veel foto’s.');
  });

  it('deletes a guide after confirmation', async () => {
    deleteGuide.mockResolvedValueOnce(undefined);
    const { wrapper, router } = await mountAt(`/app/reisleiders/${MARTIJN}`);
    await button(wrapper, 'Verwijderen').trigger('click');
    const confirm = wrapper.findAll('dialog button').find((candidate) => candidate.text() === 'Verwijderen');
    await confirm?.trigger('click');
    await flushPromises();
    expect(deleteGuide).toHaveBeenCalledWith(MARTIJN);
    expect(router.currentRoute.value.path).toBe('/app/reisleiders');
    expect(showToast).toHaveBeenCalledWith('Reisleider verwijderd.');
  });

  it('shows an error in the panel when a guide cannot be loaded', async () => {
    getGuide.mockRejectedValueOnce(new ApiError(404, 'Niet gevonden'));
    const { wrapper } = await mountAt(`/app/reisleiders/${MARTIJN}`);
    expect(wrapper.find('#guide-form').exists()).toBe(false);
    expect(wrapper.text()).toContain('Opnieuw');
  });
});
