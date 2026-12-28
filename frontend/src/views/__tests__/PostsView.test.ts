import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter, type Router } from 'vue-router';
import type { BlockCatalogResponse } from '@/api/blocks';
import { ApiError, ApiValidationError } from '@/api/errors';
import type { PostDetail, PostSummary } from '@/api/posts';
import PostsView from '../blog/PostsView.vue';

const listPosts = vi.hoisted(() => vi.fn());
const getPost = vi.hoisted(() => vi.fn());
const createPost = vi.hoisted(() => vi.fn());
const savePostDraft = vi.hoisted(() => vi.fn());
const discardPostDraft = vi.hoisted(() => vi.fn());
const publishPost = vi.hoisted(() => vi.fn());
const restorePostRevision = vi.hoisted(() => vi.fn());
const changePostSlug = vi.hoisted(() => vi.fn());
const setPostDetails = vi.hoisted(() => vi.fn());
const setPostOnline = vi.hoisted(() => vi.fn());
const deletePost = vi.hoisted(() => vi.fn());
const getBlockCatalog = vi.hoisted(() => vi.fn());
const previewPost = vi.hoisted(() => vi.fn());
const showToast = vi.hoisted(() => vi.fn());
vi.mock('@/api/posts', async (original) => ({
  ...(await original<object>()),
  listPosts,
  getPost,
  createPost,
  savePostDraft,
  discardPostDraft,
  publishPost,
  restorePostRevision,
  changePostSlug,
  setPostDetails,
  setPostOnline,
  deletePost,
}));
vi.mock('@/api/blocks', async (original) => ({ ...(await original<object>()), getBlockCatalog }));
vi.mock('@/api/preview', () => ({ previewPost }));
vi.mock('@/components/toast', async (original) => ({ ...(await original<object>()), showToast }));

const NORWAY = '3c2d1e0f-5a4b-4c3d-8e2f-1a0b9c8d7e01';
const SWEDEN = '3c2d1e0f-5a4b-4c3d-8e2f-1a0b9c8d7e02';
const CATEGORY = '5e4d3c2b-1a09-4f8e-8d7c-6b5a49382701';
const TAG = '5e4d3c2b-1a09-4f8e-8d7c-6b5a49382702';

const CATALOG: BlockCatalogResponse = {
  types: [],
  styles: [],
  limits: { blocks: 60, trip_blocks: 5 },
  sources: {},
};

function summary(overrides: Partial<PostSummary> = {}): PostSummary {
  return {
    id: NORWAY,
    slug: 'terug-van-noorwegen',
    title: 'Terug van Noorwegen',
    published: true,
    scheduled: false,
    featured: true,
    has_draft: false,
    post_date: '2026-12-01T08:30:00+00:00',
    updated_at: '2026-12-12T09:00:00+00:00',
    ...overrides,
  };
}

function detail(overrides: Partial<PostDetail> = {}): PostDetail {
  return {
    ...summary(),
    can_go_online: true,
    draft_version: 2,
    term_ids: [CATEGORY],
    state: {
      title: 'Terug van Noorwegen',
      intro: '',
      excerpt: '',
      image_media_id: null,
      seo_title: '',
      seo_description: '',
      post_date: '2026-12-01T08:30:00+00:00',
      blocks: [],
    },
    photos: {},
    revisions: [],
    term_choices: [
      { id: CATEGORY, kind: 'categorie', name: 'Reisverslagen' },
      { id: TAG, kind: 'tag', name: 'Kamperen' },
    ],
    ...overrides,
  };
}

async function mountAt(path: string): Promise<{ wrapper: ReturnType<typeof mount>; router: Router }> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/app/blog/:id?', name: 'posts', component: PostsView }],
  });
  await router.push(path);
  await router.isReady();
  const wrapper = mount(PostsView, { global: { plugins: [router] }, attachTo: document.body });
  await flushPromises();
  return { wrapper, router };
}

const button = (wrapper: ReturnType<typeof mount>, text: string) => {
  const found = wrapper.findAll('button').find((candidate) => candidate.text().trim() === text);
  if (!found) throw new Error(`no button ${text}`);
  return found;
};

const field = (wrapper: ReturnType<typeof mount>, label: string) => {
  const found = wrapper.findAll('.form-field').find((candidate) => candidate.text().startsWith(label));
  if (!found) throw new Error(`no field ${label}`);
  return found;
};

const answer = async (wrapper: ReturnType<typeof mount>, text: string) => {
  const found = wrapper.findAll('dialog[open] button').find((candidate) => candidate.text().trim() === text);
  if (!found) throw new Error(`no answer ${text}`);
  await found.trigger('click');
  await flushPromises();
};

describe('PostsView', () => {
  beforeEach(() => {
    listPosts.mockResolvedValue({
      items: [
        summary(),
        summary({ id: SWEDEN, slug: 'zweden', title: 'Zweden', scheduled: true, featured: false, has_draft: true }),
      ],
      page: 1,
      pages: 1,
      total: 2,
    });
    getPost.mockResolvedValue(detail());
    getBlockCatalog.mockResolvedValue(CATALOG);
  });
  afterEach(() => {
    vi.clearAllMocks();
    vi.useRealTimers();
    document.body.innerHTML = '';
  });

  it('lists the posts with status and filters on status and search', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const { wrapper } = await mountAt('/app/blog');
    expect(wrapper.text()).toContain('2 berichten');
    expect(wrapper.text()).toContain('Ingepland');
    expect(wrapper.text()).toContain('Uitgelicht');
    expect(listPosts).toHaveBeenLastCalledWith({ search: '', status: 'alle', page: 1 });

    await button(wrapper, 'Met concept').trigger('click');
    await flushPromises();
    expect(listPosts).toHaveBeenLastCalledWith({ search: '', status: 'concept', page: 1 });

    await wrapper.find('input[type="search"]').setValue(' zweden ');
    vi.advanceTimersByTime(300);
    await flushPromises();
    expect(listPosts).toHaveBeenLastCalledWith({ search: 'zweden', status: 'concept', page: 1 });
  });

  it('shows an error with a retry when the list fails', async () => {
    listPosts.mockRejectedValueOnce(new ApiError(500, 'Kapot'));
    const { wrapper } = await mountAt('/app/blog');
    await button(wrapper, 'Opnieuw proberen').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Terug van Noorwegen');
  });

  it('creates a post and opens it', async () => {
    createPost.mockRejectedValueOnce(new ApiValidationError('Ongeldig', { slug: ['Dit adres is al in gebruik.'] }));
    createPost.mockResolvedValueOnce(detail({ id: SWEDEN }));
    const { wrapper, router } = await mountAt('/app/blog/nieuw');
    await field(wrapper, 'Titel').find('input').setValue(' Zweden ');
    await field(wrapper, 'Adres').find('input').setValue('zweden');
    await button(wrapper, 'Aanmaken').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Dit adres is al in gebruik.');

    await wrapper.find('#post-form').trigger('submit');
    await flushPromises();
    expect(createPost).toHaveBeenLastCalledWith({ title: 'Zweden', slug: 'zweden' });
    expect(router.currentRoute.value.path).toBe(`/app/blog/${SWEDEN}`);
  });

  it('saves the date as local time and publishes the saved concept', async () => {
    savePostDraft.mockResolvedValueOnce(detail({ has_draft: true, draft_version: 3 }));
    publishPost.mockResolvedValueOnce(detail({ scheduled: true, draft_version: 4 }));
    const { wrapper } = await mountAt(`/app/blog/${NORWAY}`);
    expect(wrapper.find('input[type="date"]').element).toHaveProperty('value', '2026-12-01');
    expect(field(wrapper, 'Tijd').find('input').element.value).toBe('09:30');

    await wrapper.find('input[type="date"]').setValue('2027-03-01');
    await button(wrapper, 'Publiceren').trigger('click');
    await flushPromises();
    expect(savePostDraft).toHaveBeenCalledWith(NORWAY, 2, expect.objectContaining({ post_date: '2027-03-01T09:30' }));
    expect(publishPost).toHaveBeenCalledWith(NORWAY, 3, '');
    expect(wrapper.text()).toContain('Het bericht is ingepland');
  });

  it('saves categories, tags and featured at once', async () => {
    setPostDetails.mockRejectedValueOnce(
      new ApiValidationError('Ongeldig', { featured: ['Alleen een bericht dat online staat kan uitgelicht worden.'] }),
    );
    setPostDetails.mockResolvedValueOnce(detail({ term_ids: [CATEGORY, TAG] }));
    const { wrapper } = await mountAt(`/app/blog/${NORWAY}`);
    await button(wrapper, 'Kenmerken').trigger('click');
    expect(wrapper.text()).toContain('Reisverslagen');

    const tag = wrapper.findAll('label').find((candidate) => candidate.text().includes('Kamperen'));
    await tag?.find('input').setValue(true);
    await button(wrapper, 'Kenmerken opslaan').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Alleen een bericht dat online staat kan uitgelicht worden.');
    await button(wrapper, 'Kenmerken opslaan').trigger('click');
    await flushPromises();
    expect(setPostDetails).toHaveBeenLastCalledWith(NORWAY, { term_ids: [CATEGORY, TAG], featured: true });
    expect(showToast).toHaveBeenCalledWith('Kenmerken opgeslagen.');
  });

  it('keeps typed text that is not saved when something outside the form is saved', async () => {
    const newer = { has_draft: true, draft_version: 9 };
    changePostSlug.mockResolvedValueOnce(detail({ slug: 'noorwegen-2026' }));
    setPostDetails.mockResolvedValueOnce(detail({ slug: 'noorwegen-2026', term_ids: [] }));
    setPostOnline.mockResolvedValueOnce(detail({ slug: 'noorwegen-2026', published: false, ...newer }));
    savePostDraft.mockRejectedValueOnce(new ApiError(409, 'Iemand anders heeft dit gewijzigd.'));
    const { wrapper } = await mountAt(`/app/blog/${NORWAY}`);
    await field(wrapper, 'Titel').find('input').setValue('Een half uur typen');

    await button(wrapper, 'Kenmerken').trigger('click');
    await button(wrapper, 'Kenmerken opslaan').trigger('click');
    await flushPromises();
    await button(wrapper, 'Adres').trigger('click');
    await field(wrapper, 'Adres').find('input').setValue('noorwegen-2026');
    await button(wrapper, 'Adres wijzigen').trigger('click');
    await flushPromises();
    await button(wrapper, 'Offline halen').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('/noorwegen-2026/');
    expect(button(wrapper, 'Online zetten').exists()).toBe(true);

    await button(wrapper, 'Inhoud').trigger('click');
    expect(field(wrapper, 'Titel').find('input').element.value).toBe('Een half uur typen');
    // Someone else saved meanwhile (version 9): the own version goes along, so the server reports the conflict.
    await wrapper.find('#post-form').trigger('submit');
    await flushPromises();
    expect(savePostDraft).toHaveBeenCalledWith(NORWAY, 2, expect.objectContaining({ title: 'Een half uur typen' }));
    expect(wrapper.text()).toContain('Iemand anders heeft dit gewijzigd.');
  });

  it('shows the concept on the site in a new tab after saving what was typed', async () => {
    const tab = {
      document: document.implementation.createHTMLDocument(),
      opener: window as unknown,
      close: vi.fn(),
      location: { replace: vi.fn() },
    };
    const open = vi.spyOn(window, 'open').mockReturnValue(tab as unknown as Window);
    savePostDraft.mockResolvedValueOnce(detail({ has_draft: true, draft_version: 3 }));
    previewPost.mockResolvedValueOnce('/voorbeeld/abc/');
    const { wrapper } = await mountAt(`/app/blog/${NORWAY}`);
    expect(wrapper.find('a[target="_blank"]').attributes('href')).toBe('/terug-van-noorwegen/');

    await field(wrapper, 'Titel').find('input').setValue('Terug uit Noorwegen');
    await button(wrapper, 'Voorbeeld').trigger('click');
    expect(open).toHaveBeenCalledWith('', '_blank');
    expect(tab.document.body.textContent).toContain('Kijk dan in het tabblad van het CRM');
    await flushPromises();
    expect(savePostDraft).toHaveBeenCalledWith(NORWAY, 2, expect.objectContaining({ title: 'Terug uit Noorwegen' }));
    expect(tab.location.replace).toHaveBeenCalledWith('/voorbeeld/abc/');
    expect(tab.opener).toBeNull();

    // Nothing typed: no save. A refusal closes the empty tab, a blocked tab says what to do.
    previewPost.mockRejectedValueOnce(new ApiError(404, 'Dit bestaat niet (meer).'));
    await button(wrapper, 'Voorbeeld').trigger('click');
    await flushPromises();
    expect(savePostDraft).toHaveBeenCalledTimes(1);
    expect(tab.close).toHaveBeenCalledOnce();
    expect(wrapper.text()).toContain('Dit bestaat niet (meer).');
    open.mockReturnValueOnce(null);
    await button(wrapper, 'Voorbeeld').trigger('click');
    await flushPromises();
    expect(previewPost).toHaveBeenCalledTimes(2);
    expect(wrapper.text()).toContain('Sta pop-ups toe');
    open.mockRestore();
  });

  it('changes the address, goes offline, throws a concept away and deletes', async () => {
    getPost.mockResolvedValueOnce(detail({ has_draft: true }));
    changePostSlug.mockResolvedValueOnce(detail({ slug: 'noorwegen-2026', has_draft: true }));
    discardPostDraft.mockResolvedValueOnce(detail());
    setPostOnline.mockResolvedValueOnce(detail({ published: false, featured: false }));
    deletePost.mockResolvedValueOnce(undefined);
    const { wrapper, router } = await mountAt(`/app/blog/${NORWAY}`);

    await button(wrapper, 'Adres').trigger('click');
    await field(wrapper, 'Adres').find('input').setValue('noorwegen-2026');
    await button(wrapper, 'Adres wijzigen').trigger('click');
    await flushPromises();
    expect(changePostSlug).toHaveBeenCalledWith(NORWAY, 'noorwegen-2026');
    expect(wrapper.text()).toContain('/noorwegen-2026/');

    await button(wrapper, 'Concept weggooien').trigger('click');
    expect(discardPostDraft).not.toHaveBeenCalled();
    await answer(wrapper, 'Concept weggooien');
    expect(discardPostDraft).toHaveBeenCalledWith(NORWAY, 2);
    await button(wrapper, 'Offline halen').trigger('click');
    await flushPromises();
    expect(setPostOnline).toHaveBeenCalledWith(NORWAY, false);

    await button(wrapper, 'Verwijderen').trigger('click');
    const confirm = wrapper.findAll('dialog button').find((candidate) => candidate.text().trim() === 'Verwijderen');
    await confirm?.trigger('click');
    await flushPromises();
    expect(deletePost).toHaveBeenCalledWith(NORWAY);
    expect(router.currentRoute.value.path).toBe('/app/blog');
  });
});
