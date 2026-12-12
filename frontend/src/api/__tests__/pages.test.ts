import { afterEach, describe, expect, it, vi } from 'vitest';
import { getBlockCatalog } from '../blocks';
import { api } from '../http';
import {
  createPage,
  deletePage,
  discardPageDraft,
  getPage,
  listPages,
  movePage,
  publishPage,
  restorePageRevision,
  savePageDraft,
  setPageOnline,
  type PageState,
} from '../pages';

const STATE: PageState = {
  title: 'Over ons',
  pretitle: '',
  intro: '',
  image_media_id: null,
  seo_title: '',
  seo_description: '',
  blocks: [],
};

describe('pages api', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('lists pages with a search and reads the block catalog', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue({ items: [{ id: '1' }] });
    await expect(listPages()).resolves.toEqual([{ id: '1' }]);
    await listPages('over ons');
    await getBlockCatalog();
    expect(request).toHaveBeenNthCalledWith(1, '/api/paginas', expect.anything());
    expect(request).toHaveBeenNthCalledWith(2, '/api/paginas?zoek=over+ons', expect.anything());
    expect(request).toHaveBeenNthCalledWith(3, '/api/blokken', expect.anything());
  });

  it('sends every change with the version it was loaded at', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue(undefined);
    await getPage('a/b');
    await createPage({ title: 'X', slug: 'x', parent_id: null, homepage: false });
    await savePageDraft('a/b', 3, STATE);
    await discardPageDraft('a/b', 4);
    await publishPage('a/b', 5, 'Eerste');
    await restorePageRevision('a/b', 'r1', 6);
    await movePage('a/b', 'nieuw', 'p1');
    await setPageOnline('a/b', true);
    await deletePage('a/b');

    const calls = request.mock.calls.map(([path, options]) => [path, options.method ?? 'GET', options.body]);
    expect(calls).toEqual([
      ['/api/paginas/a%2Fb', 'GET', undefined],
      ['/api/paginas', 'POST', { title: 'X', slug: 'x', parent_id: null, homepage: false }],
      ['/api/paginas/a%2Fb/concept', 'PUT', { ...STATE, draft_version: 3 }],
      ['/api/paginas/a%2Fb/concept', 'DELETE', { draft_version: 4 }],
      ['/api/paginas/a%2Fb/publiceren', 'POST', { draft_version: 5, note: 'Eerste' }],
      ['/api/paginas/a%2Fb/versies/r1/terugzetten', 'POST', { draft_version: 6 }],
      ['/api/paginas/a%2Fb/adres', 'PATCH', { slug: 'nieuw', parent_id: 'p1' }],
      ['/api/paginas/a%2Fb/online', 'PATCH', { online: true }],
      ['/api/paginas/a%2Fb', 'DELETE', undefined],
    ]);
  });
});
