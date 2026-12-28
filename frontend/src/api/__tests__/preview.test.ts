import { afterEach, describe, expect, it, vi } from 'vitest';
import { api } from '../http';
import { previewPage, previewPost, previewSchema } from '../preview';

describe('preview api', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('asks for a temporary address of a page and of a post', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue({ path: '/voorbeeld/abc/' });
    await expect(previewPage('1')).resolves.toBe('/voorbeeld/abc/');
    await previewPost('2');
    expect(request).toHaveBeenNthCalledWith(1, '/api/paginas/1/voorbeeld', expect.objectContaining({ method: 'POST' }));
    expect(request).toHaveBeenNthCalledWith(2, '/api/blog/2/voorbeeld', expect.objectContaining({ method: 'POST' }));
  });

  it('only accepts an address of the preview itself', () => {
    expect(previewSchema.safeParse({ path: '/voorbeeld/aB3/' }).success).toBe(true);
    expect(previewSchema.safeParse({ path: 'https://example.com/voorbeeld/aB3/' }).success).toBe(false);
    expect(previewSchema.safeParse({ path: '//example.com/' }).success).toBe(false);
  });
});
