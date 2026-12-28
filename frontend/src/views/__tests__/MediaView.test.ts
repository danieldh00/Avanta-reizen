import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter, type Router } from 'vue-router';
import { ApiError, ApiValidationError } from '@/api/errors';
import type { MediaDetail, MediaSummary } from '@/api/media';
import MediaView from '../media/MediaView.vue';

const listMedia = vi.hoisted(() => vi.fn());
const getMedia = vi.hoisted(() => vi.fn());
const uploadMedia = vi.hoisted(() => vi.fn());
const updateMedia = vi.hoisted(() => vi.fn());
const deleteMedia = vi.hoisted(() => vi.fn());
const listMediaCountries = vi.hoisted(() => vi.fn());
const showToast = vi.hoisted(() => vi.fn());
vi.mock('@/api/media', async (original) => ({
  ...(await original<object>()),
  listMedia,
  getMedia,
  uploadMedia,
  updateMedia,
  deleteMedia,
  listMediaCountries,
}));
vi.mock('@/components/toast', async (original) => ({ ...(await original<object>()), showToast }));

const ID = '0b5e8f1c-3c3a-4f7e-9a51-2c9d6f0e4b11';
const NORWAY = '6f1c2a9e-1d3b-4c55-8e0a-9b7d3e2f1a01';
const SWEDEN = '6f1c2a9e-1d3b-4c55-8e0a-9b7d3e2f1a02';
const COUNTRIES = [
  { id: NORWAY, name: 'Noorwegen' },
  { id: SWEDEN, name: 'Zweden' },
];

function summary(overrides: Partial<MediaSummary> = {}): MediaSummary {
  return {
    id: ID,
    status: 'ready',
    failure_reason: '',
    title: 'Kamp in Zweden',
    alt_text: 'Tenten aan een meer',
    width: 2400,
    height: 1600,
    thumbnail_url: '/api-media/0b/a-400.webp',
    created_at: '2026-12-11T09:00:00+00:00',
    ...overrides,
  };
}

function detail(overrides: Partial<MediaDetail> = {}): MediaDetail {
  return {
    ...summary(),
    source: 'upload',
    caption: '',
    photographer: '',
    bytes: 1000,
    variants: [
      { width: 400, url: '/api-media/0b/a-400.webp' },
      { width: 800, url: '/api-media/0b/a-800.webp' },
    ],
    countries: [],
    updated_at: '2026-12-11T09:00:00+00:00',
    ...overrides,
  };
}

const page = (items: MediaSummary[], total = items.length) => ({ items, page: 1, pages: 1, total });

async function mountAt(path: string): Promise<{ wrapper: ReturnType<typeof mount>; router: Router }> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/app/fotobibliotheek/:id?', name: 'media', component: MediaView }],
  });
  await router.push(path);
  await router.isReady();
  const wrapper = mount(MediaView, { global: { plugins: [router] }, attachTo: document.body });
  await flushPromises();
  return { wrapper, router };
}

function chooseFiles(wrapper: ReturnType<typeof mount>, files: File[]): Promise<void> {
  const input = wrapper.find<HTMLInputElement>('input[type="file"]');
  Object.defineProperty(input.element, 'files', { value: files, configurable: true });
  return input.trigger('change');
}

describe('MediaView', () => {
  beforeEach(() => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    listMediaCountries.mockResolvedValue(COUNTRIES);
  });
  afterEach(() => {
    vi.useRealTimers();
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('shows the photos with their count and opens one in the panel', async () => {
    listMedia.mockResolvedValue(page([summary()], 1));
    getMedia.mockResolvedValueOnce(detail());
    const { wrapper, router } = await mountAt('/app/fotobibliotheek');

    expect(listMedia).toHaveBeenCalledWith({ search: '', page: 1, country: '' });
    expect(wrapper.text()).toContain("1 foto's");
    expect(wrapper.find('img').attributes('alt')).toBe('Tenten aan een meer');

    await wrapper.find('li button').trigger('click');
    await flushPromises();
    expect(router.currentRoute.value.fullPath).toBe(`/app/fotobibliotheek/${ID}`);
    expect(getMedia).toHaveBeenCalledWith(ID);
    expect(wrapper.find('.media-panel__preview').attributes('src')).toBe('/api-media/0b/a-800.webp');
    expect(wrapper.text()).toContain('2400 × 1600 px');
  });

  it('names a photo without title', async () => {
    listMedia.mockResolvedValue(page([summary({ title: '', alt_text: '' })]));
    const { wrapper } = await mountAt('/app/fotobibliotheek');
    expect(wrapper.find('li button').text()).toBe('Zonder titel');
  });

  it('shows an empty state and an error that can be retried', async () => {
    listMedia.mockRejectedValueOnce(new ApiError(500, 'Serverfout.')).mockResolvedValueOnce(page([]));
    const { wrapper } = await mountAt('/app/fotobibliotheek');

    expect(wrapper.text()).toContain('Serverfout.');
    await wrapper
      .findAll('button')
      .find((button) => button.text() === 'Opnieuw proberen')
      ?.trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain("Geen foto's gevonden");
  });

  it('searches after a short pause and goes back to the first page', async () => {
    listMedia.mockResolvedValue({ items: [summary()], page: 1, pages: 3, total: 120 });
    const { wrapper } = await mountAt('/app/fotobibliotheek');

    await wrapper.find('.list-pagination button:last-child').trigger('click');
    await flushPromises();
    expect(listMedia).toHaveBeenLastCalledWith({ search: '', page: 2, country: '' });
    await wrapper.find('input[type="search"]').setValue('zweden');
    await vi.advanceTimersByTimeAsync(300);
    await flushPromises();

    expect(listMedia).toHaveBeenLastCalledWith({ search: 'zweden', page: 1, country: '' });
  });

  it('filters on a country and shows a failed upload with its state', async () => {
    listMedia.mockResolvedValue(page([summary({ status: 'failed', thumbnail_url: null })]));
    const { wrapper } = await mountAt('/app/fotobibliotheek');
    expect(wrapper.find('li button').text()).toContain('Mislukt');

    await wrapper.find('select').setValue(NORWAY);
    await flushPromises();
    expect(listMedia).toHaveBeenLastCalledWith({ search: '', page: 1, country: NORWAY });
  });

  it('stops checking when the screen is left while a request is under way', async () => {
    let finish: (value: unknown) => void = () => undefined;
    listMedia.mockReturnValueOnce(new Promise((resolve) => (finish = resolve)));
    const { wrapper } = await mountAt('/app/fotobibliotheek');
    wrapper.unmount();
    finish(page([summary({ status: 'processing' })]));
    await vi.advanceTimersByTimeAsync(10_000);
    expect(listMedia).toHaveBeenCalledTimes(1);
  });

  it('checks again while a photo is being processed', async () => {
    listMedia
      .mockResolvedValueOnce(page([summary({ status: 'processing', thumbnail_url: null })]))
      .mockResolvedValueOnce(page([summary()]));
    const { wrapper } = await mountAt('/app/fotobibliotheek');

    expect(wrapper.text()).toContain('Wordt verwerkt');
    await vi.advanceTimersByTimeAsync(3000);
    await flushPromises();
    expect(listMedia).toHaveBeenCalledTimes(2);
    expect(wrapper.text()).not.toContain('Wordt verwerkt');
  });

  it('uploads the chosen photos and reloads the list', async () => {
    listMedia.mockResolvedValue(page([]));
    uploadMedia.mockResolvedValue(detail({ status: 'processing' }));
    const { wrapper } = await mountAt('/app/fotobibliotheek');

    await chooseFiles(wrapper, [new File(['a'], 'a.jpg'), new File(['b'], 'b.jpg')]);
    await flushPromises();

    expect(uploadMedia).toHaveBeenCalledTimes(2);
    expect(showToast).toHaveBeenCalledWith("2 foto's toegevoegd; ze worden verwerkt.");
    expect(listMedia).toHaveBeenCalledTimes(2);
  });

  it('opens a single new photo in the panel', async () => {
    listMedia.mockResolvedValue(page([]));
    uploadMedia.mockResolvedValueOnce(detail({ status: 'processing' }));
    getMedia.mockResolvedValueOnce(detail({ status: 'processing', variants: [] }));
    const { wrapper, router } = await mountAt('/app/fotobibliotheek');

    await chooseFiles(wrapper, [new File(['a'], 'a.jpg')]);
    await flushPromises();

    expect(showToast).toHaveBeenCalledWith('Foto toegevoegd; hij wordt verwerkt.');
    expect(router.currentRoute.value.fullPath).toBe(`/app/fotobibliotheek/${ID}`);
  });

  it('shows why an upload was refused, with the file name when there were more', async () => {
    listMedia.mockResolvedValue(page([]));
    uploadMedia
      .mockResolvedValueOnce(detail())
      .mockRejectedValueOnce(new ApiValidationError('Fout', { file: ['Kies een JPEG-, PNG- of WebP-foto.'] }));
    const { wrapper } = await mountAt('/app/fotobibliotheek');

    await chooseFiles(wrapper, [new File(['a'], 'a.jpg'), new File(['b'], 'b.gif')]);
    await flushPromises();
    expect(wrapper.text()).toContain('b.gif: Kies een JPEG-, PNG- of WebP-foto.');
    expect(showToast).toHaveBeenCalledWith('Foto toegevoegd; hij wordt verwerkt.');

    uploadMedia.mockRejectedValueOnce(new ApiError(429, 'Te veel pogingen.'));
    await chooseFiles(wrapper, [new File(['c'], 'c.jpg')]);
    await flushPromises();
    expect(wrapper.text()).toContain('Te veel pogingen.');
  });

  it('goes on after a refused photo and stops at any other error', async () => {
    listMedia.mockResolvedValue(page([]));
    uploadMedia.mockReset();
    uploadMedia
      .mockResolvedValueOnce(detail())
      .mockRejectedValueOnce(new ApiValidationError('Fout', { file: ['Deze foto is te klein.'] }))
      .mockResolvedValueOnce(detail());
    const { wrapper } = await mountAt('/app/fotobibliotheek');
    const files = ['a.jpg', 'b.jpg', 'c.jpg'].map((name) => new File([name], name));

    await chooseFiles(wrapper, files);
    await flushPromises();
    expect(uploadMedia).toHaveBeenCalledTimes(3);
    expect(wrapper.text()).toContain('b.jpg: Deze foto is te klein.');
    expect(showToast).toHaveBeenCalledWith("2 foto's toegevoegd; ze worden verwerkt.");

    uploadMedia
      .mockResolvedValueOnce(detail())
      .mockRejectedValueOnce(new ApiError(413, 'Het bestand is te groot.'))
      .mockResolvedValueOnce(detail());
    await chooseFiles(wrapper, files);
    await flushPromises();
    expect(uploadMedia).toHaveBeenCalledTimes(6);
    expect(wrapper.text()).toContain('b.jpg: Het bestand is te groot.');

    uploadMedia.mockResolvedValueOnce(detail()).mockRejectedValueOnce(new ApiError(429, 'Te veel pogingen.'));
    await chooseFiles(wrapper, files);
    await flushPromises();
    expect(uploadMedia).toHaveBeenCalledTimes(8);
    expect(wrapper.text()).toContain("Te veel pogingen. Niet verstuurd: 2 van de 3 foto's, vanaf b.jpg.");
  });

  it('names at most five refused photos', async () => {
    listMedia.mockResolvedValue(page([]));
    uploadMedia.mockReset();
    uploadMedia.mockRejectedValue(new ApiValidationError('Fout', { file: ['Te klein.'] }));
    const { wrapper } = await mountAt('/app/fotobibliotheek');

    await chooseFiles(
      wrapper,
      Array.from({ length: 7 }, (_, index) => new File(['x'], `${String(index)}.jpg`)),
    );
    await flushPromises();
    expect(wrapper.text()).toContain('4.jpg: Te klein. En nog 2 geweigerd.');
    expect(wrapper.text()).not.toContain('5.jpg');
  });

  it('saves only the changed texts and empties a cleared one', async () => {
    listMedia.mockResolvedValue(page([summary()]));
    getMedia.mockResolvedValueOnce(detail({ photographer: 'Anna' }));
    updateMedia.mockResolvedValueOnce(detail({ title: 'Meer', photographer: '' }));
    const { wrapper } = await mountAt(`/app/fotobibliotheek/${ID}`);

    const inputs = wrapper.findAll('.media-panel input');
    await inputs[0]?.setValue('Meer');
    await inputs[3]?.setValue('');
    await wrapper.find('#media-form').trigger('submit');
    await flushPromises();

    expect(updateMedia).toHaveBeenCalledWith(ID, { title: 'Meer', photographer: '' });
    expect(wrapper.find('.photo-grid').exists()).toBe(true);
    expect(showToast).toHaveBeenCalledWith('Foto opgeslagen.');
    expect(listMedia).toHaveBeenCalledTimes(2);
  });

  it('shows the countries on a photo and saves a changed choice', async () => {
    listMedia.mockResolvedValue(page([summary()]));
    getMedia.mockResolvedValueOnce(detail({ countries: [{ id: SWEDEN, name: 'Zweden' }] }));
    updateMedia.mockResolvedValueOnce(detail({ countries: COUNTRIES }));
    const { wrapper } = await mountAt(`/app/fotobibliotheek/${ID}`);

    expect(wrapper.find('.multi-select__chosen').text()).toContain('Zweden');
    const boxes = wrapper.findAll('.multi-select__option input');
    expect(boxes).toHaveLength(2);
    await boxes[0]?.trigger('change');
    await wrapper.find('#media-form').trigger('submit');
    await flushPromises();

    expect(updateMedia).toHaveBeenCalledWith(ID, { country_ids: [SWEDEN, NORWAY] });
  });

  it('keeps the chosen countries when the list of countries does not load', async () => {
    listMediaCountries.mockReset();
    listMediaCountries.mockRejectedValue(new ApiError(500, 'Mislukt'));
    listMedia.mockResolvedValue(page([summary()]));
    getMedia.mockResolvedValueOnce(detail({ countries: [{ id: SWEDEN, name: 'Zweden' }] }));
    const { wrapper } = await mountAt(`/app/fotobibliotheek/${ID}`);

    expect(wrapper.find('.multi-select__chosen').text()).toContain('Zweden');
    await wrapper.find('#media-form').trigger('submit');
    await flushPromises();
    expect(updateMedia).not.toHaveBeenCalled();
  });

  it('shows field errors from the server and does not call the server without changes', async () => {
    listMedia.mockResolvedValue(page([summary()]));
    getMedia.mockResolvedValueOnce(detail());
    updateMedia.mockRejectedValueOnce(
      new ApiValidationError('De titel is te lang.', { title: ['De titel is te lang.'] }),
    );
    const { wrapper } = await mountAt(`/app/fotobibliotheek/${ID}`);

    await wrapper.find('#media-form').trigger('submit');
    await flushPromises();
    expect(updateMedia).not.toHaveBeenCalled();

    await wrapper.find('.media-panel input').setValue('Heel lang');
    await wrapper.find('#media-form').trigger('submit');
    await flushPromises();
    expect(wrapper.findAll('.form-field__error').map((error) => error.text())).toContain('De titel is te lang.');
  });

  it('deletes a photo after confirmation and closes the panel', async () => {
    listMedia.mockResolvedValue(page([summary()]));
    getMedia.mockResolvedValueOnce(detail({ status: 'failed', failure_reason: 'De foto is te klein.', variants: [] }));
    deleteMedia.mockResolvedValueOnce(undefined);
    const { wrapper, router } = await mountAt(`/app/fotobibliotheek/${ID}`);

    expect(wrapper.text()).toContain('Deze foto kon niet worden verwerkt. De foto is te klein.');
    const remove = wrapper.findAll('button').find((button) => button.text() === 'Verwijderen');
    await remove?.trigger('click');
    const confirm = wrapper.findAll('dialog button').find((button) => button.text() === 'Verwijderen');
    await confirm?.trigger('click');
    await flushPromises();

    expect(deleteMedia).toHaveBeenCalledWith(ID);
    expect(showToast).toHaveBeenCalledWith('Foto verwijderd.');
    expect(router.currentRoute.value.fullPath).toBe('/app/fotobibliotheek');
  });

  it('reports a failed delete and a photo that cannot be loaded', async () => {
    listMedia.mockResolvedValue(page([summary()]));
    getMedia.mockResolvedValueOnce(detail()).mockRejectedValueOnce(new ApiError(404, 'Niet gevonden.'));
    deleteMedia.mockRejectedValueOnce(new ApiError(500, 'Kapot.'));
    const { wrapper, router } = await mountAt(`/app/fotobibliotheek/${ID}`);

    await wrapper
      .findAll('button')
      .find((button) => button.text() === 'Verwijderen')
      ?.trigger('click');
    await wrapper
      .findAll('dialog button')
      .find((button) => button.text() === 'Verwijderen')
      ?.trigger('click');
    await flushPromises();
    expect(wrapper.find('.media-panel').text()).toContain('Kapot.');

    await router.push('/app/fotobibliotheek/1c5e8f1c-3c3a-4f7e-9a51-2c9d6f0e4b11');
    await flushPromises();
    expect(wrapper.text()).toContain('Niet gevonden.');
  });

  it('checks an open photo again while it is being processed', async () => {
    listMedia.mockResolvedValue(page([summary()]));
    getMedia.mockResolvedValueOnce(detail({ status: 'processing', variants: [] })).mockResolvedValueOnce(detail());
    const { wrapper } = await mountAt(`/app/fotobibliotheek/${ID}`);

    expect(wrapper.text()).toContain('Wordt verwerkt');
    await vi.advanceTimersByTimeAsync(3000);
    await flushPromises();
    expect(getMedia).toHaveBeenCalledTimes(2);
    expect(wrapper.text()).toContain('Klaar');
  });

  it('keeps what someone types while the photo is being processed', async () => {
    listMedia.mockResolvedValue(page([summary()]));
    getMedia.mockResolvedValueOnce(detail({ status: 'processing', variants: [] })).mockResolvedValueOnce(detail());
    const { wrapper } = await mountAt(`/app/fotobibliotheek/${ID}`);

    await wrapper.get('.media-panel input').setValue('Aan het typen');
    await vi.advanceTimersByTimeAsync(3000);
    await flushPromises();
    expect(wrapper.text()).toContain('Klaar');
    expect((wrapper.get('.media-panel input').element as HTMLInputElement).value).toBe('Aan het typen');
  });

  it('stops checking when the panel closes during a check', async () => {
    listMedia.mockResolvedValue(page([summary()]));
    let finish: (loaded: MediaDetail) => void = () => undefined;
    getMedia.mockReturnValueOnce(new Promise<MediaDetail>((resolve) => (finish = resolve)));
    const { router } = await mountAt(`/app/fotobibliotheek/${ID}`);
    await router.push('/app/fotobibliotheek');
    finish(detail({ status: 'processing' }));
    await flushPromises();
    await vi.advanceTimersByTimeAsync(6000);
    expect(getMedia).toHaveBeenCalledTimes(1);
  });

  it('goes to the last page that still exists when a page is empty', async () => {
    listMedia.mockResolvedValueOnce({ ...page([summary()]), pages: 2, total: 49 });
    listMedia.mockResolvedValueOnce({ ...page([]), page: 2, total: 48 });
    listMedia.mockResolvedValueOnce({ ...page([summary()]), total: 48 });
    const { wrapper } = await mountAt('/app/fotobibliotheek');
    await wrapper
      .findAll('.list-pagination button')
      .find((button) => button.text().endsWith('2'))
      ?.trigger('click');
    await flushPromises();
    expect(listMedia.mock.calls.map((call: unknown[]) => (call[0] as { page: number }).page)).toEqual([1, 2, 1]);
    expect(wrapper.find('.photo-grid').exists()).toBe(true);
  });
});
