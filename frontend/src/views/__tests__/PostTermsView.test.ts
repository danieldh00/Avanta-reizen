import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { PostTermDetail, PostTermSummary } from '@/api/cms';
import { PhotoField } from '@/components';
import { ApiError, ApiValidationError } from '@/api/errors';
import PostTermsView from '../cms/PostTermsView.vue';
import { button, confirmDelete, mountScreen } from './cms-helpers';

const listPostTerms = vi.hoisted(() => vi.fn());
const getPostTerm = vi.hoisted(() => vi.fn());
const createPostTerm = vi.hoisted(() => vi.fn());
const updatePostTerm = vi.hoisted(() => vi.fn());
const deletePostTerm = vi.hoisted(() => vi.fn());
const setPostTermImage = vi.hoisted(() => vi.fn());
const showToast = vi.hoisted(() => vi.fn());
vi.mock('@/api/cms', async (original) => ({
  ...(await original<object>()),
  listPostTerms,
  getPostTerm,
  createPostTerm,
  updatePostTerm,
  deletePostTerm,
  setPostTermImage,
}));
vi.mock('@/components/toast', async (original) => ({ ...(await original<object>()), showToast }));

const T1 = 'a1000000-0000-4000-8000-000000000001';
const summary = (overrides: Partial<PostTermSummary> = {}): PostTermSummary => ({
  id: T1,
  kind: 'categorie',
  slug: 'reisverhalen',
  name: 'Reisverhalen',
  sort_order: 0,
  path: '/category/reisverhalen/',
  ...overrides,
});
const detail = (overrides: Partial<PostTermDetail> = {}): PostTermDetail => ({
  ...summary(),
  intro: '',
  image: null,
  updated_at: '2026-12-12T08:00:00+01:00',
  ...overrides,
});
const TAG = summary({ id: 'tag-id', kind: 'tag', slug: 'afrika', name: 'Afrika', path: '/tag/afrika/' });

describe('PostTermsView', () => {
  beforeEach(() => {
    listPostTerms.mockResolvedValue([summary(), TAG]);
    getPostTerm.mockResolvedValue(detail());
  });
  afterEach(() => {
    vi.clearAllMocks();
    document.body.innerHTML = '';
  });

  it('shows categories first, tags on request and searches', async () => {
    const { wrapper } = await mountScreen(
      PostTermsView,
      '/app/blog/categorieen-en-tags/:id?',
      '/app/blog/categorieen-en-tags',
    );
    expect(wrapper.text()).toContain('/category/reisverhalen/');
    expect(wrapper.text()).not.toContain('Afrika');
    await button(wrapper, 'Tags 1').trigger('click');
    expect(wrapper.text()).toContain('/tag/afrika/');
    await wrapper.find('input[type="search"]').setValue('xyz');
    expect(wrapper.text()).not.toContain('/tag/afrika/');
  });

  it('creates a tag and switches to the tags', async () => {
    createPostTerm.mockResolvedValue(detail({ id: 'tag-id', kind: 'tag', name: 'Afrika' }));
    const { wrapper, router } = await mountScreen(
      PostTermsView,
      '/app/blog/categorieen-en-tags/:id?',
      '/app/blog/categorieen-en-tags/nieuw',
    );
    await wrapper.find('#post-term-form select').setValue('tag');
    await wrapper.find('#post-term-form input').setValue(' Afrika ');
    await wrapper.find('#post-term-form').trigger('submit');
    await flushPromises();
    expect(createPostTerm).toHaveBeenCalledWith({ kind: 'tag', name: 'Afrika', slug: '', intro: '', sort_order: 0 });
    expect(showToast).toHaveBeenCalledWith('Tag aangemaakt.');
    expect(router.currentRoute.value.path).toBe('/app/blog/categorieen-en-tags/tag-id');
  });

  it('changes a term without its kind and shows field errors', async () => {
    updatePostTerm.mockRejectedValueOnce(new ApiValidationError('Ongeldig', { slug: ['Dit adres bestaat al.'] }));
    const { wrapper } = await mountScreen(
      PostTermsView,
      '/app/blog/categorieen-en-tags/:id?',
      `/app/blog/categorieen-en-tags/${T1}`,
    );
    expect(wrapper.find('#post-term-form select').exists()).toBe(false);
    await wrapper.find('#post-term-form').trigger('submit');
    await flushPromises();
    expect(updatePostTerm).toHaveBeenCalledWith(T1, {
      name: 'Reisverhalen',
      slug: 'reisverhalen',
      intro: '',
      sort_order: 0,
    });
    expect(wrapper.text()).toContain('Dit adres bestaat al.');

    updatePostTerm.mockResolvedValueOnce(detail());
    await wrapper.find('#post-term-form').trigger('submit');
    await flushPromises();
    expect(showToast).toHaveBeenCalledWith('Categorie opgeslagen.');
  });

  it('keeps the typed introduction when the photo is chosen or removed', async () => {
    const image = { id: 'm1', title: 'Vuur', alt_text: 'Kampvuur', thumbnail_url: null };
    getPostTerm.mockResolvedValueOnce(detail({ image }));
    setPostTermImage.mockResolvedValueOnce(detail({ image: null }));
    const { wrapper } = await mountScreen(
      PostTermsView,
      '/app/blog/categorieen-en-tags/:id?',
      `/app/blog/categorieen-en-tags/${T1}`,
    );
    await wrapper.find('#post-term-form textarea').setValue('Een nieuwe inleiding');
    wrapper.findComponent(PhotoField).vm.$emit('change', null);
    await flushPromises();
    expect(setPostTermImage).toHaveBeenCalledWith(T1, null);
    expect(wrapper.findComponent(PhotoField).props('photo')).toBeNull();
    expect(wrapper.find<HTMLTextAreaElement>('#post-term-form textarea').element.value).toBe('Een nieuwe inleiding');
  });

  it('deletes a term after confirmation', async () => {
    deletePostTerm.mockResolvedValue(undefined);
    const { wrapper, router } = await mountScreen(
      PostTermsView,
      '/app/blog/categorieen-en-tags/:id?',
      `/app/blog/categorieen-en-tags/${T1}`,
    );
    await confirmDelete(wrapper);
    expect(deletePostTerm).toHaveBeenCalledWith(T1);
    expect(router.currentRoute.value.path).toBe('/app/blog/categorieen-en-tags');
  });

  it('shows load errors with a retry', async () => {
    listPostTerms.mockRejectedValueOnce(new ApiError(500, 'Kapot'));
    getPostTerm.mockRejectedValueOnce(new ApiError(500, 'Kapot'));
    const { wrapper } = await mountScreen(
      PostTermsView,
      '/app/blog/categorieen-en-tags/:id?',
      `/app/blog/categorieen-en-tags/${T1}`,
    );
    const retries = wrapper.findAll('button').filter((candidate) => candidate.text().trim() === 'Opnieuw proberen');
    expect(retries.length).toBe(2);
    for (const retry of retries) await retry.trigger('click');
    await flushPromises();
    expect(listPostTerms).toHaveBeenCalledTimes(2);
    expect(getPostTerm).toHaveBeenCalledTimes(2);
  });
});
