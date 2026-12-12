import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { ListHeader } from '@/api/cms';
import { ApiError, ApiValidationError } from '@/api/errors';
import ListHeadersView from '../cms/ListHeadersView.vue';
import { button, mountScreen } from './cms-helpers';

const listListHeaders = vi.hoisted(() => vi.fn());
const updateListHeader = vi.hoisted(() => vi.fn());
const setListHeaderImage = vi.hoisted(() => vi.fn());
const listMedia = vi.hoisted(() => vi.fn());
const showToast = vi.hoisted(() => vi.fn());
vi.mock('@/api/cms', async (original) => ({
  ...(await original<object>()),
  listListHeaders,
  updateListHeader,
  setListHeaderImage,
}));
vi.mock('@/api/media', async (original) => ({ ...(await original<object>()), listMedia }));
vi.mock('@/components/toast', async (original) => ({ ...(await original<object>()), showToast }));

const header = (overrides: Partial<ListHeader> = {}): ListHeader => ({
  key: 'blog',
  label: 'Blog',
  path: '/blog/',
  pretitle: 'campfire stories',
  title: 'Weblog',
  introduction: 'Lees mee.',
  image: null,
  updated_at: '2026-12-12T08:00:00+01:00',
  ...overrides,
});
const BOOKING = header({ key: 'aanmelden', label: 'Aanmelden (formulier bij een reis)', path: '', title: 'Aanmelden' });

describe('ListHeadersView', () => {
  beforeEach(() => {
    listListHeaders.mockResolvedValue([header(), BOOKING]);
  });
  afterEach(() => {
    vi.clearAllMocks();
    document.body.innerHTML = '';
  });

  it('lists the pages and opens one', async () => {
    const { wrapper, router } = await mountScreen(ListHeadersView, '/app/lijstpaginas/:key?', '/app/lijstpaginas');
    expect(wrapper.text()).toContain('Bij elke reis');
    await router.push('/app/lijstpaginas/blog');
    await flushPromises();
    expect((wrapper.find('#list-header-form input').element as HTMLInputElement).value).toBe('campfire stories');
  });

  it('saves the texts and shows field errors', async () => {
    updateListHeader.mockRejectedValueOnce(new ApiValidationError('Ongeldig', { title: ['Vul een titel in.'] }));
    const { wrapper } = await mountScreen(ListHeadersView, '/app/lijstpaginas/:key?', '/app/lijstpaginas/blog');
    await wrapper.findAll('#list-header-form input')[1]?.setValue('  ');
    await wrapper.find('#list-header-form').trigger('submit');
    await flushPromises();
    expect(updateListHeader).toHaveBeenCalledWith('blog', {
      pretitle: 'campfire stories',
      title: '',
      introduction: 'Lees mee.',
    });
    expect(wrapper.text()).toContain('Vul een titel in.');

    updateListHeader.mockResolvedValueOnce(header({ title: 'Verhalen' }));
    await wrapper.findAll('#list-header-form input')[1]?.setValue('Verhalen');
    await wrapper.find('#list-header-form').trigger('submit');
    await flushPromises();
    expect(showToast).toHaveBeenCalledWith('Kop opgeslagen.');
    expect(wrapper.text()).toContain('Verhalen');
  });

  it('chooses a photo from the library', async () => {
    listMedia.mockResolvedValue({
      items: [
        {
          id: 'm1',
          status: 'ready',
          title: 'Kampvuur',
          alt_text: '',
          width: 800,
          height: 600,
          thumbnail_url: '/m1.webp',
          created_at: '2026-12-12T08:00:00+01:00',
        },
      ],
      page: 1,
      pages: 1,
      total: 1,
    });
    setListHeaderImage.mockResolvedValue(
      header({ image: { id: 'm1', title: 'Kampvuur', alt_text: '', thumbnail_url: '/m1.webp' } }),
    );
    const { wrapper } = await mountScreen(ListHeadersView, '/app/lijstpaginas/:key?', '/app/lijstpaginas/blog');
    await button(wrapper, 'Foto kiezen').trigger('click');
    await flushPromises();
    await wrapper.find('.photo-grid__tile').trigger('click');
    await button(wrapper, 'Kiezen').trigger('click');
    await flushPromises();
    expect(setListHeaderImage).toHaveBeenCalledWith('blog', 'm1');
    expect(wrapper.find('.photo-field__image').attributes('src')).toBe('/m1.webp');
  });

  it('shows a load error with a retry', async () => {
    listListHeaders.mockRejectedValueOnce(new ApiError(500, 'Kapot'));
    const { wrapper } = await mountScreen(ListHeadersView, '/app/lijstpaginas/:key?', '/app/lijstpaginas');
    await button(wrapper, 'Opnieuw proberen').trigger('click');
    await flushPromises();
    expect(listListHeaders).toHaveBeenCalledTimes(2);
  });
});
