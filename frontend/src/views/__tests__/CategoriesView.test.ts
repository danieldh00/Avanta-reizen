import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter, type Router } from 'vue-router';
import type { CategoryDetail, CategorySummary } from '@/api/categories';
import { ApiError, ApiValidationError } from '@/api/errors';
import type { MediaSummary } from '@/api/media';
import { unsavedGuard, unsavedQuestion } from '@/composables/useUnsavedChanges';
import CategoriesView from '../trips/CategoriesView.vue';

const listCategories = vi.hoisted(() => vi.fn());
const getCategory = vi.hoisted(() => vi.fn());
const createCategory = vi.hoisted(() => vi.fn());
const updateCategory = vi.hoisted(() => vi.fn());
const deleteCategory = vi.hoisted(() => vi.fn());
const setCategoryImage = vi.hoisted(() => vi.fn());
const mergeCategory = vi.hoisted(() => vi.fn());
const listMedia = vi.hoisted(() => vi.fn());
const showToast = vi.hoisted(() => vi.fn());
vi.mock('@/api/categories', async (original) => ({
  ...(await original<object>()),
  listCategories,
  getCategory,
  createCategory,
  updateCategory,
  deleteCategory,
  setCategoryImage,
  mergeCategory,
}));
vi.mock('@/api/media', async (original) => ({ ...(await original<object>()), listMedia }));
vi.mock('@/components/toast', async (original) => ({ ...(await original<object>()), showToast }));

const KAMP = '0b5e8f1c-3c3a-4f7e-9a51-2c9d6f0e4b11';
const SA = '1c5e8f1c-3c3a-4f7e-9a51-2c9d6f0e4b11';
const SA2 = '2d5e8f1c-3c3a-4f7e-9a51-2c9d6f0e4b11';

function summary(overrides: Partial<CategorySummary> = {}): CategorySummary {
  return {
    id: KAMP,
    slug: 'kamperen',
    name: 'Kamperen',
    kind: 'type',
    iso_code: null,
    sort_order: 0,
    show_on_home: true,
    photo_count: 0,
    ...overrides,
  };
}

function detail(overrides: Partial<CategoryDetail> = {}): CategoryDetail {
  return {
    ...summary(),
    icon: 'kamperen',
    intro: '',
    body_html: '',
    image: null,
    updated_at: '2026-12-11T09:00:00+00:00',
    ...overrides,
  };
}

const ALL = [
  summary(),
  summary({
    id: SA,
    slug: 'saudi-arabie',
    name: 'Saudi-Arabië',
    kind: 'bestemming',
    iso_code: 'SA',
    show_on_home: false,
  }),
  summary({
    id: SA2,
    slug: 'saudi-arabie-2',
    name: 'Saudi-Arabië',
    kind: 'bestemming',
    iso_code: null,
    show_on_home: false,
  }),
];

function photo(overrides: Partial<MediaSummary> = {}): MediaSummary {
  return {
    id: 'm1',
    status: 'ready',
    failure_reason: '',
    title: 'Woestijn',
    alt_text: '',
    width: 800,
    height: 600,
    thumbnail_url: '/api-media/m1-400.webp',
    created_at: '2026-12-11T09:00:00+00:00',
    ...overrides,
  };
}

async function mountAt(path: string): Promise<{ wrapper: ReturnType<typeof mount>; router: Router }> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/app/reistypes-en-landen/:id?', name: 'trip-categories', component: CategoriesView }],
  });
  await router.push(path);
  await router.isReady();
  const wrapper = mount(CategoriesView, { global: { plugins: [router] }, attachTo: document.body });
  await flushPromises();
  return { wrapper, router };
}

const button = (wrapper: ReturnType<typeof mount>, text: string) => {
  const found = wrapper.findAll('button').find((candidate) => candidate.text().trim() === text);
  if (!found) throw new Error(`no button ${text}`);
  return found;
};

describe('CategoriesView', () => {
  beforeEach(() => {
    listCategories.mockResolvedValue(ALL);
    getCategory.mockResolvedValue(detail());
  });
  afterEach(() => {
    vi.clearAllMocks();
    document.body.innerHTML = '';
  });

  it('shows the travel types first and filters on kind and text', async () => {
    const { wrapper } = await mountAt('/app/reistypes-en-landen');
    expect(wrapper.text()).toContain('Kamperen');
    expect(wrapper.text()).not.toContain('Saudi-Arabië');

    await button(wrapper, 'Landen 2').trigger('click');
    expect(wrapper.text()).toContain('SA · /saudi-arabie/');
    expect(wrapper.text()).not.toContain('Kamperen');

    await button(wrapper, 'Alle 3').trigger('click');
    await wrapper.find('input[type="search"]').setValue('arabie-2');
    expect(wrapper.text()).toContain('/saudi-arabie-2/');
    expect(wrapper.text()).not.toContain('/saudi-arabie/');
  });

  it('shows an error with a retry when the list fails', async () => {
    listCategories.mockRejectedValueOnce(new ApiError(500, 'Kapot'));
    const { wrapper } = await mountAt('/app/reistypes-en-landen');
    expect(wrapper.text()).toContain('Opnieuw');
    await button(wrapper, 'Opnieuw proberen').trigger('click');
    await flushPromises();
    expect(listCategories).toHaveBeenCalledTimes(2);
  });

  it('creates a category and opens it', async () => {
    createCategory.mockResolvedValue(detail({ id: 'new-id', name: 'Wintersport' }));
    const { wrapper, router } = await mountAt('/app/reistypes-en-landen/nieuw');
    expect(getCategory).not.toHaveBeenCalled();

    await wrapper.find('#category-form input').setValue(' Wintersport ');
    await wrapper.find('#category-form select').setValue('type');
    const sortInput = wrapper.findAll('#category-form input').at(2);
    await sortInput?.setValue('5');
    await wrapper.find('#category-form').trigger('submit');
    await flushPromises();

    expect(createCategory).toHaveBeenCalledWith(
      expect.objectContaining({ name: 'Wintersport', kind: 'type', sort_order: 5, slug: '' }),
    );
    expect(router.currentRoute.value.path).toBe('/app/reistypes-en-landen/new-id');
  });

  it('sends only the changed fields and shows field errors', async () => {
    updateCategory.mockRejectedValueOnce(
      new ApiValidationError('Ongeldig', { sort_order: ['Vul een heel getal in.'] }),
    );
    const { wrapper } = await mountAt(`/app/reistypes-en-landen/${KAMP}`);

    const sortInput = wrapper.findAll('#category-form input').at(2);
    await sortInput?.setValue('vijf');
    await wrapper.find('#category-form').trigger('submit');
    await flushPromises();
    expect(updateCategory).toHaveBeenCalledWith(KAMP, { sort_order: 'vijf' });
    expect(wrapper.text()).toContain('Vul een heel getal in.');

    updateCategory.mockResolvedValueOnce(detail({ sort_order: 5 }));
    await sortInput?.setValue('5');
    await wrapper.find('#category-form').trigger('submit');
    await flushPromises();
    expect(updateCategory).toHaveBeenLastCalledWith(KAMP, { sort_order: 5 });
    expect(showToast).toHaveBeenCalledWith('Categorie opgeslagen.');
  });

  it('saves nothing when nothing changed', async () => {
    const { wrapper } = await mountAt(`/app/reistypes-en-landen/${KAMP}`);
    await wrapper.find('#category-form').trigger('submit');
    await flushPromises();
    expect(updateCategory).not.toHaveBeenCalled();
  });

  it('deletes after confirmation and shows a refusal', async () => {
    deleteCategory.mockRejectedValueOnce(new ApiValidationError('Ongeldig', { category: ["Er hangen foto's aan."] }));
    const { wrapper, router } = await mountAt(`/app/reistypes-en-landen/${KAMP}`);

    await button(wrapper, 'Verwijderen').trigger('click');
    const confirm = wrapper.findAll('dialog button').find((candidate) => candidate.text() === 'Verwijderen');
    await confirm?.trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain("Er hangen foto's aan.");

    deleteCategory.mockResolvedValueOnce(undefined);
    await button(wrapper, 'Verwijderen').trigger('click');
    await confirm?.trigger('click');
    await flushPromises();
    expect(router.currentRoute.value.path).toBe('/app/reistypes-en-landen');
    expect(showToast).toHaveBeenCalledWith('Categorie verwijderd.');
  });

  it('merges a duplicate into a category of the same kind', async () => {
    getCategory.mockResolvedValue(detail({ ...ALL[2], icon: '', intro: '' }));
    mergeCategory.mockResolvedValue(detail({ ...ALL[1], icon: '', intro: '' }));
    const { wrapper, router } = await mountAt(`/app/reistypes-en-landen/${SA2}`);

    const select = wrapper.find('.category-merge select');
    expect(select.findAll('option').map((option) => option.text())).toEqual(['Kies een categorie', 'Saudi-Arabië']);
    await select.setValue(SA);
    await button(wrapper, 'Samenvoegen').trigger('click');
    const confirm = wrapper.findAll('dialog button').find((candidate) => candidate.text() === 'Samenvoegen');
    await confirm?.trigger('click');
    await flushPromises();

    expect(mergeCategory).toHaveBeenCalledWith(SA2, SA);
    expect(router.currentRoute.value.path).toBe(`/app/reistypes-en-landen/${SA}`);
  });

  it('does not ask about typed text after a merge', async () => {
    getCategory.mockResolvedValue(detail({ ...ALL[2], icon: '', intro: '' }));
    mergeCategory.mockResolvedValue(detail({ ...ALL[1], icon: '', intro: '' }));
    const { wrapper, router } = await mountAt(`/app/reistypes-en-landen/${SA2}`);
    router.beforeEach(unsavedGuard);
    await wrapper.find('#category-form input').setValue('Iets anders');
    await wrapper.find('.category-merge select').setValue(SA);
    await button(wrapper, 'Samenvoegen').trigger('click');
    await wrapper
      .findAll('dialog button')
      .find((candidate) => candidate.text() === 'Samenvoegen')
      ?.trigger('click');
    await flushPromises();
    expect(unsavedQuestion.value).toBe(false);
    expect(router.currentRoute.value.path).toBe(`/app/reistypes-en-landen/${SA}`);
    wrapper.unmount();
  });

  it('keeps typed text when a photo is chosen', async () => {
    listMedia.mockResolvedValue({ items: [photo()], page: 1, pages: 1, total: 1 });
    setCategoryImage.mockResolvedValueOnce(
      detail({ image: { id: 'm1', title: 'Woestijn', thumbnail_url: '/api-media/m1-400.webp' } }),
    );
    const { wrapper } = await mountAt(`/app/reistypes-en-landen/${KAMP}`);
    const name = wrapper.find('#category-form input');
    await name.setValue('Kamperen met tent');
    await button(wrapper, 'Foto kiezen').trigger('click');
    await flushPromises();
    await wrapper.find('.photo-grid__tile').trigger('click');
    await button(wrapper, 'Kiezen').trigger('click');
    await flushPromises();
    expect(wrapper.find('.photo-field__image').exists()).toBe(true);
    expect((name.element as HTMLInputElement).value).toBe('Kamperen met tent');
    wrapper.unmount();
  });

  it('picks a ready photo from the library and removes it again', async () => {
    listMedia.mockResolvedValue({
      items: [photo()],
      page: 1,
      pages: 1,
      total: 1,
    });
    setCategoryImage.mockResolvedValueOnce(
      detail({ image: { id: 'm1', title: 'Woestijn', thumbnail_url: '/api-media/m1-400.webp' } }),
    );
    const { wrapper } = await mountAt(`/app/reistypes-en-landen/${KAMP}`);
    expect(wrapper.text()).toContain('Nog geen foto.');

    await button(wrapper, 'Foto kiezen').trigger('click');
    await flushPromises();
    const tiles = wrapper.findAll('.photo-grid__tile');
    expect(tiles).toHaveLength(1);
    expect(listMedia).toHaveBeenLastCalledWith({ search: '', page: 1, readyOnly: true });
    await tiles[0]?.trigger('click');
    await button(wrapper, 'Kiezen').trigger('click');
    await flushPromises();
    expect(setCategoryImage).toHaveBeenCalledWith(KAMP, 'm1');
    expect(wrapper.find('.photo-field__image').attributes('src')).toBe('/api-media/m1-400.webp');

    setCategoryImage.mockResolvedValueOnce(detail());
    await button(wrapper, 'Geen foto').trigger('click');
    await flushPromises();
    expect(setCategoryImage).toHaveBeenLastCalledWith(KAMP, null);
    expect(wrapper.text()).toContain('Nog geen foto.');
  });

  it('sends nothing when no photo or the same photo is chosen', async () => {
    listMedia.mockResolvedValue({ items: [photo()], page: 1, pages: 1, total: 1 });
    const { wrapper } = await mountAt(`/app/reistypes-en-landen/${KAMP}`);
    await button(wrapper, 'Foto kiezen').trigger('click');
    await flushPromises();
    await button(wrapper, 'Kiezen').trigger('click');
    await flushPromises();
    expect(setCategoryImage).not.toHaveBeenCalled();
  });

  it('shows why a photo was refused', async () => {
    listMedia.mockResolvedValue({ items: [photo()], page: 1, pages: 1, total: 1 });
    setCategoryImage.mockRejectedValueOnce(
      new ApiValidationError('Ongeldig', { media_id: ['Kies een foto die klaar is.'] }),
    );
    const { wrapper } = await mountAt(`/app/reistypes-en-landen/${KAMP}`);
    await button(wrapper, 'Foto kiezen').trigger('click');
    await flushPromises();
    await wrapper.find('.photo-grid__tile').trigger('click');
    await button(wrapper, 'Kiezen').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Kies een foto die klaar is.');
  });

  it('shows an error in the panel when a category cannot be loaded', async () => {
    getCategory.mockRejectedValueOnce(new ApiError(404, 'Niet gevonden'));
    const { wrapper } = await mountAt(`/app/reistypes-en-landen/${KAMP}`);
    expect(wrapper.find('#category-form').exists()).toBe(false);
  });
});
