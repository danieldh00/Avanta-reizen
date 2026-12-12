import { afterEach, describe, expect, it, vi } from 'vitest';
import * as cms from '../cms';
import { api } from '../http';

describe('cms api', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('turns a sort-order text into a number only when it is a whole number', () => {
    expect(cms.sortInput(' 5 ')).toBe(5);
    expect(cms.sortInput('-3')).toBe(-3);
    expect(cms.sortInput('vijf')).toBe('vijf');
  });

  it('calls every FAQ, menu, header and term address with the right method and an escaped id', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue({ data: [], max_per_kind: 200 });
    const faq = { question: 'V', category_id: 'c', answer_html: '<p>A</p>', sort_order: 0 };
    const item = { menu: 'hoofd' as const, parent_id: null, label: 'L', href: '/l/', sort_order: 0 };
    const term = { kind: 'tag' as const, name: 'N', slug: '', intro: '', sort_order: 0 };

    await cms.getFaqOverview();
    await cms.getFaq('a/b');
    await cms.createFaq(faq);
    await cms.updateFaq('a/b', { question: 'W' });
    await cms.deleteFaq('a/b');
    await cms.createFaqCategory({ name: 'C', sort_order: 0 });
    await cms.updateFaqCategory('a/b', { name: 'D' });
    await cms.deleteFaqCategory('a/b');
    await cms.getMenus();
    await cms.createMenuItem(item);
    await cms.updateMenuItem('a/b', { label: 'M' });
    await cms.deleteMenuItem('a/b');
    await expect(cms.listListHeaders()).resolves.toEqual([]);
    await cms.getListHeader('faq');
    await cms.updateListHeader('faq', { title: 'T' });
    await cms.setListHeaderImage('faq', null);
    await expect(cms.listPostTerms()).resolves.toEqual([]);
    await cms.getPostTerm('a/b');
    await cms.createPostTerm(term);
    await cms.updatePostTerm('a/b', { name: 'O' });
    await cms.setPostTermImage('a/b', 'm1');
    await cms.deletePostTerm('a/b');

    const calls = request.mock.calls.map(
      ([path, options]) => `${(options as { method?: string }).method ?? 'GET'} ${path}`,
    );
    expect(calls).toEqual([
      'GET /api/faq',
      'GET /api/faq/vragen/a%2Fb',
      'POST /api/faq/vragen',
      'PATCH /api/faq/vragen/a%2Fb',
      'DELETE /api/faq/vragen/a%2Fb',
      'POST /api/faq/categorieen',
      'PATCH /api/faq/categorieen/a%2Fb',
      'DELETE /api/faq/categorieen/a%2Fb',
      'GET /api/menus',
      'POST /api/menus',
      'PATCH /api/menus/a%2Fb',
      'DELETE /api/menus/a%2Fb',
      'GET /api/lijstpaginas',
      'GET /api/lijstpaginas/faq',
      'PATCH /api/lijstpaginas/faq',
      'PUT /api/lijstpaginas/faq/foto',
      'GET /api/blog/categorieen-en-tags',
      'GET /api/blog/categorieen-en-tags/a%2Fb',
      'POST /api/blog/categorieen-en-tags',
      'PATCH /api/blog/categorieen-en-tags/a%2Fb',
      'PUT /api/blog/categorieen-en-tags/a%2Fb/foto',
      'DELETE /api/blog/categorieen-en-tags/a%2Fb',
    ]);
    expect(request).toHaveBeenCalledWith(
      '/api/blog/categorieen-en-tags/a%2Fb/foto',
      expect.objectContaining({ body: { media_id: 'm1' } }),
    );
  });
});
