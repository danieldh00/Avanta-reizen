import { afterEach, describe, expect, it, vi } from 'vitest';
import { api } from '../http';
import { deleteMedia, getMedia, listMedia, updateMedia, uploadMedia } from '../media';

describe('media api', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('lists a page and only sends a search when there is one', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue({ items: [], page: 1, pages: 1, total: 0 });

    await listMedia({ search: '', page: 1 });
    await listMedia({ search: 'kamp & zee', page: 2 });

    expect(request).toHaveBeenNthCalledWith(1, '/api/media?pagina=1', expect.anything());
    expect(request).toHaveBeenNthCalledWith(2, '/api/media?pagina=2&zoek=kamp+%26+zee', expect.anything());
  });

  it('reads, changes and deletes one photo with an escaped id', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue(undefined);

    await getMedia('a/b');
    await updateMedia('a/b', { title: 'Kamp' });
    await deleteMedia('a/b');

    expect(request).toHaveBeenNthCalledWith(1, '/api/media/a%2Fb', expect.anything());
    expect(request).toHaveBeenNthCalledWith(
      2,
      '/api/media/a%2Fb',
      expect.objectContaining({ method: 'PATCH', body: { title: 'Kamp' } }),
    );
    expect(request).toHaveBeenNthCalledWith(3, '/api/media/a%2Fb', expect.objectContaining({ method: 'DELETE' }));
  });

  it('uploads the file as FormData', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue(undefined);
    const file = new File(['x'], 'kamp.jpg', { type: 'image/jpeg' });

    await uploadMedia(file);

    const options = request.mock.calls[0]?.[1];
    expect(options?.method).toBe('POST');
    expect(options?.body).toBeInstanceOf(FormData);
    expect((options?.body as FormData).get('file')).toBe(file);
  });
});
