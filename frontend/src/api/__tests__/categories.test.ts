import { afterEach, describe, expect, it, vi } from 'vitest';
import {
  createCategory,
  deleteCategory,
  getCategory,
  listCategories,
  mergeCategory,
  setCategoryImage,
  updateCategory,
} from '../categories';
import { api } from '../http';

describe('categories api', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('lists all categories and unwraps the items', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue({ items: [{ id: '1' }] });

    await expect(listCategories()).resolves.toEqual([{ id: '1' }]);
    expect(request).toHaveBeenCalledWith('/api/reistypes-en-landen', expect.anything());
  });

  it('reads, creates, changes and deletes with an escaped id', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue(undefined);
    const input = {
      name: 'Kamperen',
      slug: '',
      kind: 'type' as const,
      icon: '',
      intro: '',
      body_html: '',
      sort_order: 0,
      show_on_home: false,
    };

    await getCategory('a/b');
    await createCategory(input);
    await updateCategory('a/b', { name: 'Kamp' });
    await deleteCategory('a/b');

    expect(request).toHaveBeenNthCalledWith(1, '/api/reistypes-en-landen/a%2Fb', expect.anything());
    expect(request).toHaveBeenNthCalledWith(
      2,
      '/api/reistypes-en-landen',
      expect.objectContaining({ method: 'POST', body: input }),
    );
    expect(request).toHaveBeenNthCalledWith(
      3,
      '/api/reistypes-en-landen/a%2Fb',
      expect.objectContaining({ method: 'PATCH', body: { name: 'Kamp' } }),
    );
    expect(request).toHaveBeenNthCalledWith(
      4,
      '/api/reistypes-en-landen/a%2Fb',
      expect.objectContaining({ method: 'DELETE' }),
    );
  });

  it('sets or removes the photo and merges into a target', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue(undefined);

    await setCategoryImage('c1', 'm1');
    await setCategoryImage('c1', null);
    await mergeCategory('c1', 'c2');

    expect(request).toHaveBeenNthCalledWith(
      1,
      '/api/reistypes-en-landen/c1/foto',
      expect.objectContaining({ method: 'PUT', body: { media_id: 'm1' } }),
    );
    expect(request).toHaveBeenNthCalledWith(
      2,
      '/api/reistypes-en-landen/c1/foto',
      expect.objectContaining({ body: { media_id: null } }),
    );
    expect(request).toHaveBeenNthCalledWith(
      3,
      '/api/reistypes-en-landen/c1/samenvoegen',
      expect.objectContaining({ method: 'POST', body: { target_id: 'c2' } }),
    );
  });
});
