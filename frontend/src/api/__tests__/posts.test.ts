import { afterEach, describe, expect, it, vi } from 'vitest';
import { api } from '../http';
import {
  changePostSlug,
  createPost,
  deletePost,
  discardPostDraft,
  getPost,
  listPosts,
  publishPost,
  restorePostRevision,
  savePostDraft,
  setPostDetails,
  setPostOnline,
  type PostStateInput,
} from '../posts';

const STATE: PostStateInput = {
  title: 'Terug',
  intro: '',
  excerpt: '',
  image_media_id: null,
  seo_title: '',
  seo_description: '',
  post_date: '2027-03-01T09:30',
  blocks: [],
};

describe('posts api', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('lists a page of posts with status, page and search', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue({ items: [] });
    await listPosts({ search: '', status: 'alle', page: 1 });
    await listPosts({ search: 'noorwegen', status: 'ingepland', page: 2 });
    expect(request).toHaveBeenNthCalledWith(1, '/api/blog?status=alle&pagina=1', expect.anything());
    expect(request).toHaveBeenNthCalledWith(2, '/api/blog?status=ingepland&pagina=2&zoek=noorwegen', expect.anything());
  });

  it('sends every change to the right address', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue(undefined);
    await getPost('a/b');
    await createPost({ title: 'X', slug: 'x' });
    await savePostDraft('a/b', 3, STATE);
    await discardPostDraft('a/b', 4);
    await publishPost('a/b', 5, '');
    await restorePostRevision('a/b', 'r1', 6);
    await changePostSlug('a/b', 'nieuw');
    await setPostDetails('a/b', { term_ids: ['t1'], featured: true });
    await setPostOnline('a/b', false);
    await deletePost('a/b');

    const calls = request.mock.calls.map(([path, options]) => [path, options.method ?? 'GET', options.body]);
    expect(calls).toEqual([
      ['/api/blog/a%2Fb', 'GET', undefined],
      ['/api/blog', 'POST', { title: 'X', slug: 'x' }],
      ['/api/blog/a%2Fb/concept', 'PUT', { ...STATE, draft_version: 3 }],
      ['/api/blog/a%2Fb/concept', 'DELETE', { draft_version: 4 }],
      ['/api/blog/a%2Fb/publiceren', 'POST', { draft_version: 5, note: '' }],
      ['/api/blog/a%2Fb/versies/r1/terugzetten', 'POST', { draft_version: 6 }],
      ['/api/blog/a%2Fb/adres', 'PATCH', { slug: 'nieuw' }],
      ['/api/blog/a%2Fb/kenmerken', 'PATCH', { term_ids: ['t1'], featured: true }],
      ['/api/blog/a%2Fb/online', 'PATCH', { online: false }],
      ['/api/blog/a%2Fb', 'DELETE', undefined],
    ]);
  });
});
