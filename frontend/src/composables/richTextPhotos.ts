import { getMedia } from '@/api/media';
import type { RichTextPhotos } from '@/components';
import { loadLibraryTiles } from './photoLibrary';

/** The widest version of a photo in a text; the text column of the site is never wider. */
const MAX_WIDTH = 1600;

/** Photos from the library for the text editor (prop `photos` of RichTextEditor and BlockEditor). */
export const richTextPhotos: RichTextPhotos = {
  load: loadLibraryTiles,
  async source(id) {
    const photo = await getMedia(id);
    const byWidth = [...photo.variants].sort((first, second) => second.width - first.width);
    const variant = byWidth.find(({ width }) => width <= MAX_WIDTH) ?? byWidth.at(-1);
    if (variant === undefined) throw new Error('Photo without versions');
    return { src: variant.url, alt: photo.alt_text };
  },
};
