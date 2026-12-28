import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter, type Router } from 'vue-router';
import type { BlockCatalogResponse } from '@/api/blocks';
import { ApiError, ApiValidationError } from '@/api/errors';
import type { PageDetail, PageSummary } from '@/api/pages';
import PagesView from '../pages/PagesView.vue';

const listPages = vi.hoisted(() => vi.fn());
const getPage = vi.hoisted(() => vi.fn());
const createPage = vi.hoisted(() => vi.fn());
const savePageDraft = vi.hoisted(() => vi.fn());
const discardPageDraft = vi.hoisted(() => vi.fn());
const publishPage = vi.hoisted(() => vi.fn());
const restorePageRevision = vi.hoisted(() => vi.fn());
const movePage = vi.hoisted(() => vi.fn());
const setPageOnline = vi.hoisted(() => vi.fn());
const deletePage = vi.hoisted(() => vi.fn());
const getBlockCatalog = vi.hoisted(() => vi.fn());
const previewPage = vi.hoisted(() => vi.fn());
const showToast = vi.hoisted(() => vi.fn());
vi.mock('@/api/pages', async (original) => ({
  ...(await original<object>()),
  listPages,
  getPage,
  createPage,
  savePageDraft,
  discardPageDraft,
  publishPage,
  restorePageRevision,
  movePage,
  setPageOnline,
  deletePage,
}));
vi.mock('@/api/blocks', async (original) => ({ ...(await original<object>()), getBlockCatalog }));
vi.mock('@/api/preview', () => ({ previewPage }));
vi.mock('@/components/toast', async (original) => ({ ...(await original<object>()), showToast }));

const ABOUT = '0b9e4a52-2f4c-4a1e-9d0f-6c1f2a3b4c01';
const TEAM = '0b9e4a52-2f4c-4a1e-9d0f-6c1f2a3b4c02';
const HOME = '0b9e4a52-2f4c-4a1e-9d0f-6c1f2a3b4c03';

const CATALOG: BlockCatalogResponse = {
  types: [
    {
      type: 'kop',
      label: 'Kop',
      help: '',
      home_only: false,
      style: {},
      fields: [{ name: 'titel', label: 'Kop', kind: 'text', required: true, max: 200 }],
    },
  ],
  styles: [],
  limits: { blocks: 60, trip_blocks: 5 },
  sources: {},
};

function summary(overrides: Partial<PageSummary> = {}): PageSummary {
  return {
    id: ABOUT,
    path: '/over-ons/',
    title: 'Over ons',
    published: true,
    has_draft: false,
    updated_at: '2026-12-12T09:00:00+00:00',
    ...overrides,
  };
}

function detail(overrides: Partial<PageDetail> = {}): PageDetail {
  return {
    ...summary(),
    homepage: false,
    slug: 'over-ons',
    parent_path: null,
    can_go_online: true,
    draft_version: 2,
    state: {
      title: 'Over ons',
      pretitle: '',
      intro: '',
      image_media_id: null,
      seo_title: '',
      seo_description: '',
      blocks: [{ id: 'b000000000001', type: 'kop', data: { titel: 'Wie wij zijn' }, style: {} }],
    },
    photos: {},
    revisions: [
      { id: 'r1', version: 1, note: 'Eerste', published_by: 'Redactie', published_at: '2026-12-11T09:00:00+00:00' },
    ],
    ...overrides,
  };
}

async function mountAt(path: string): Promise<{ wrapper: ReturnType<typeof mount>; router: Router }> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/app/paginas/:id?', name: 'pages', component: PagesView }],
  });
  await router.push(path);
  await router.isReady();
  const wrapper = mount(PagesView, { global: { plugins: [router] }, attachTo: document.body });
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

describe('PagesView', () => {
  beforeEach(() => {
    listPages.mockResolvedValue([
      summary(),
      summary({ id: TEAM, path: '/over-ons/team/', title: 'Team', published: false, has_draft: true }),
    ]);
    getPage.mockResolvedValue(detail());
    getBlockCatalog.mockResolvedValue(CATALOG);
  });
  afterEach(() => {
    vi.clearAllMocks();
    document.body.innerHTML = '';
  });

  it('lists the pages with status and concept and searches on title and address', async () => {
    const { wrapper } = await mountAt('/app/paginas');
    expect(wrapper.text()).toContain('/over-ons/team/');
    expect(wrapper.text()).toContain('Concept');
    expect(wrapper.text()).toContain('2 van 2');

    await wrapper.find('input[type="search"]').setValue('team');
    expect(wrapper.text()).toContain('1 van 2');
  });

  it('shows an error with a retry when the list fails', async () => {
    listPages.mockRejectedValueOnce(new ApiError(500, 'Kapot'));
    const { wrapper } = await mountAt('/app/paginas');
    await button(wrapper, 'Opnieuw proberen').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Over ons');
  });

  it('creates a page under another page and opens it', async () => {
    createPage.mockRejectedValueOnce(
      new ApiValidationError('Ongeldig', { slug: ['Dit adres gebruikt de site zelf.'] }),
    );
    createPage.mockResolvedValueOnce(detail({ id: TEAM }));
    const { wrapper, router } = await mountAt('/app/paginas/nieuw');
    expect(wrapper.text()).toContain('Dit is de homepage');

    await field(wrapper, 'Titel').find('input').setValue(' Team ');
    await field(wrapper, 'Onder pagina').find('select').setValue(ABOUT);
    expect(wrapper.text()).toContain('De pagina wordt /over-ons/<adres>/.');
    await field(wrapper, 'Adres').find('input').setValue('reis');
    await button(wrapper, 'Aanmaken').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Dit adres gebruikt de site zelf.');

    await field(wrapper, 'Adres').find('input').setValue('team');
    await wrapper.find('#page-form').trigger('submit');
    await flushPromises();
    expect(createPage).toHaveBeenLastCalledWith({ title: 'Team', slug: 'team', parent_id: ABOUT, homepage: false });
    expect(router.currentRoute.value.path).toBe(`/app/paginas/${TEAM}`);
  });

  it('creates the homepage when there is none', async () => {
    createPage.mockResolvedValueOnce(detail({ id: HOME, path: '/', homepage: true }));
    const { wrapper } = await mountAt('/app/paginas/nieuw');
    await field(wrapper, 'Titel').find('input').setValue('Home');
    await wrapper.find('#page-form input[type="checkbox"]').setValue(true);
    expect(wrapper.text()).not.toContain('Onder pagina');
    await wrapper.find('#page-form').trigger('submit');
    await flushPromises();
    expect(createPage).toHaveBeenCalledWith({ title: 'Home', slug: '', parent_id: null, homepage: true });
  });

  it('saves the concept, shows a conflict and publishes the saved concept', async () => {
    savePageDraft.mockRejectedValueOnce(new ApiError(409, 'Dit is intussen ergens anders gewijzigd.'));
    savePageDraft.mockResolvedValueOnce(detail({ title: 'Over Avanta', has_draft: true, draft_version: 3 }));
    publishPage.mockResolvedValueOnce(detail({ title: 'Over Avanta', draft_version: 4 }));
    const { wrapper } = await mountAt(`/app/paginas/${ABOUT}`);
    expect(button(wrapper, 'Concept opslaan').attributes('disabled')).toBeDefined();
    expect(button(wrapper, 'Publiceren').attributes('disabled')).toBeDefined();

    await field(wrapper, 'Titel').find('input').setValue('Over Avanta');
    expect(wrapper.text()).toContain('nog niet zijn opgeslagen');
    await wrapper.find('#page-form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('Dit is intussen ergens anders gewijzigd.');

    await button(wrapper, 'Publiceren').trigger('click');
    await flushPromises();
    expect(savePageDraft).toHaveBeenLastCalledWith(ABOUT, 2, expect.objectContaining({ title: 'Over Avanta' }));
    expect(publishPage).toHaveBeenCalledWith(ABOUT, 3, '');
    expect(showToast).toHaveBeenCalledWith('Pagina gepubliceerd.');
  });

  it('shows the concept on the site in a new tab after saving what was typed', async () => {
    const tab = {
      document: document.implementation.createHTMLDocument(),
      opener: window as unknown,
      close: vi.fn(),
      location: { replace: vi.fn() },
    };
    const open = vi.spyOn(window, 'open').mockReturnValue(tab as unknown as Window);
    savePageDraft.mockResolvedValueOnce(detail({ has_draft: true, draft_version: 3 }));
    previewPage.mockResolvedValueOnce('/voorbeeld/abc/');
    const { wrapper } = await mountAt(`/app/paginas/${ABOUT}`);
    expect(wrapper.find('a[target="_blank"]').attributes('href')).toBe('/over-ons/');

    await field(wrapper, 'Titel').find('input').setValue('Over Avanta');
    await button(wrapper, 'Voorbeeld').trigger('click');
    expect(open).toHaveBeenCalledWith('', '_blank');
    expect(tab.document.body.textContent).toContain('Kijk dan in het tabblad van het CRM');
    await flushPromises();
    expect(savePageDraft).toHaveBeenCalledWith(ABOUT, 2, expect.objectContaining({ title: 'Over Avanta' }));
    expect(tab.location.replace).toHaveBeenCalledWith('/voorbeeld/abc/');
    expect(tab.opener).toBeNull();

    // Nothing typed: no save. A refusal closes the empty tab, a blocked tab says what to do.
    previewPage.mockRejectedValueOnce(new ApiError(404, 'Dit bestaat niet (meer).'));
    await button(wrapper, 'Voorbeeld').trigger('click');
    await flushPromises();
    expect(savePageDraft).toHaveBeenCalledTimes(1);
    expect(tab.close).toHaveBeenCalledOnce();
    expect(wrapper.text()).toContain('Dit bestaat niet (meer).');
    open.mockReturnValueOnce(null);
    await button(wrapper, 'Voorbeeld').trigger('click');
    await flushPromises();
    expect(previewPage).toHaveBeenCalledTimes(2);
    expect(wrapper.text()).toContain('Sta pop-ups toe');
    open.mockRestore();
  });

  it('shows errors of the blocks next to the block after publishing', async () => {
    getPage.mockResolvedValueOnce(detail({ has_draft: true }));
    publishPage.mockRejectedValueOnce(new ApiValidationError('Ongeldig', { 'blocks.0.titel': ['Vul dit veld in.'] }));
    const { wrapper } = await mountAt(`/app/paginas/${ABOUT}`);
    await button(wrapper, 'Publiceren').trigger('click');
    await flushPromises();
    expect(savePageDraft).not.toHaveBeenCalled();
    expect(wrapper.find('.block-editor__body').text()).toContain('Vul dit veld in.');
  });

  it('throws a concept away and switches the page offline', async () => {
    getPage.mockResolvedValueOnce(detail({ has_draft: true }));
    discardPageDraft.mockResolvedValueOnce(detail());
    setPageOnline.mockResolvedValueOnce(detail({ published: false }));
    const { wrapper } = await mountAt(`/app/paginas/${ABOUT}`);
    await button(wrapper, 'Concept weggooien').trigger('click');
    expect(discardPageDraft).not.toHaveBeenCalled();
    await answer(wrapper, 'Concept weggooien');
    expect(discardPageDraft).toHaveBeenCalledWith(ABOUT, 2);

    await button(wrapper, 'Offline halen').trigger('click');
    await flushPromises();
    expect(setPageOnline).toHaveBeenCalledWith(ABOUT, false);
    expect(button(wrapper, 'Online zetten').exists()).toBe(true);
  });

  it.each([
    [true, 'Alle wijzigingen sinds de laatste publicatie gaan weg.'],
    [false, 'Er is nog nooit iets gepubliceerd'],
  ])('says what is left after throwing a concept away (published or imported: %s)', async (online, text) => {
    getPage.mockResolvedValueOnce(detail({ has_draft: true, revisions: [], can_go_online: online }));
    const { wrapper } = await mountAt(`/app/paginas/${ABOUT}`);
    await button(wrapper, 'Concept weggooien').trigger('click');
    expect(wrapper.find('dialog[open]').text()).toContain(text);
  });

  it('keeps typed text after a new address and asks before a version replaces it', async () => {
    movePage.mockResolvedValueOnce(detail({ path: '/over-avanta/', slug: 'over-avanta' }));
    setPageOnline.mockResolvedValueOnce(detail({ published: false }));
    restorePageRevision.mockResolvedValueOnce(detail({ has_draft: true, draft_version: 3 }));
    const { wrapper } = await mountAt(`/app/paginas/${ABOUT}`);
    await field(wrapper, 'Titel').find('input').setValue('Wie zijn wij');
    await button(wrapper, 'Adres').trigger('click');
    await button(wrapper, 'Adres wijzigen').trigger('click');
    await flushPromises();
    await button(wrapper, 'Offline halen').trigger('click');
    await flushPromises();
    await button(wrapper, 'Inhoud').trigger('click');
    expect(field(wrapper, 'Titel').find('input').element.value).toBe('Wie zijn wij');

    const versions = wrapper.findAll('[role="tab"]').find((tab) => tab.text().startsWith('Versies'));
    await versions?.trigger('click');
    await button(wrapper, 'Versie 1 terugzetten').trigger('click');
    expect(wrapper.find('dialog[open]').text()).toContain('Dat concept wordt niet bewaard.');
    await answer(wrapper, 'Annuleren');
    expect(restorePageRevision).not.toHaveBeenCalled();
    await button(wrapper, 'Versie 1 terugzetten').trigger('click');
    await answer(wrapper, 'Versie terugzetten');
    expect(restorePageRevision).toHaveBeenCalledWith(ABOUT, 'r1', 2);
    await button(wrapper, 'Inhoud').trigger('click');
    expect(field(wrapper, 'Titel').find('input').element.value).toBe('Over ons');
  });

  it('moves the page to a new address and restores a version', async () => {
    movePage.mockResolvedValueOnce(detail({ path: '/over-avanta/', slug: 'over-avanta' }));
    restorePageRevision.mockResolvedValueOnce(detail({ has_draft: true, draft_version: 3 }));
    const { wrapper } = await mountAt(`/app/paginas/${ABOUT}`);

    await button(wrapper, 'Adres').trigger('click');
    // A page is never placed under itself or its subpages.
    expect(field(wrapper, 'Onder pagina').text()).not.toContain('/over-ons/team/');
    await field(wrapper, 'Adres').find('input').setValue('over-avanta');
    await button(wrapper, 'Adres wijzigen').trigger('click');
    await flushPromises();
    expect(movePage).toHaveBeenCalledWith(ABOUT, 'over-avanta', null);

    await wrapper
      .findAll('[role="tab"]')
      .find((tab) => tab.text().startsWith('Versies'))
      ?.trigger('click');
    expect(wrapper.text()).toContain('Redactie');
    await button(wrapper, 'Versie 1 terugzetten').trigger('click');
    await flushPromises();
    expect(restorePageRevision).toHaveBeenCalledWith(ABOUT, 'r1', 2);
  });

  it('edits the texts for search engines and deletes after confirmation', async () => {
    savePageDraft.mockResolvedValueOnce(detail({ has_draft: true, draft_version: 3 }));
    deletePage.mockResolvedValueOnce(undefined);
    const { wrapper, router } = await mountAt(`/app/paginas/${ABOUT}`);
    await button(wrapper, 'Zoekmachines').trigger('click');
    await field(wrapper, 'Titel voor zoekmachines').find('input').setValue('Over Avanta Reizen');
    await wrapper.find('#page-form').trigger('submit');
    await flushPromises();
    expect(savePageDraft).toHaveBeenCalledWith(ABOUT, 2, expect.objectContaining({ seo_title: 'Over Avanta Reizen' }));

    await button(wrapper, 'Verwijderen').trigger('click');
    const dialog = wrapper.findAll('dialog button').find((candidate) => candidate.text().trim() === 'Verwijderen');
    await dialog?.trigger('click');
    await flushPromises();
    expect(deletePage).toHaveBeenCalledWith(ABOUT);
    expect(router.currentRoute.value.path).toBe('/app/paginas');
  });

  it('shows the homepage address as fixed', async () => {
    getPage.mockResolvedValueOnce(detail({ id: HOME, path: '/', homepage: true, slug: '' }));
    const { wrapper } = await mountAt(`/app/paginas/${HOME}`);
    await button(wrapper, 'Adres').trigger('click');
    expect(wrapper.text()).toContain('De homepage staat altijd op /.');
  });
});
