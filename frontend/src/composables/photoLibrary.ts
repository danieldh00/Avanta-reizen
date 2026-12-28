import { listMedia } from '@/api/media';
import type { PhotoPage, PhotoTile } from '@/components';

/**
 * Searches the photo library for a photo picker (PhotoField, PhotoListField): one page of matches (title,
 * description or country), only photos that are ready, as tiles. A photo without title is named "Zonder titel".
 */
export async function loadLibraryTiles(search: string, page: number): Promise<PhotoPage> {
  const found = await listMedia({ search, page, readyOnly: true });
  return {
    tiles: found.items.map((photo) => ({
      id: photo.id,
      title: photo.title === '' ? 'Zonder titel' : photo.title,
      alt: photo.alt_text,
      thumbnailUrl: photo.thumbnail_url,
    })),
    hasMore: found.page < found.pages,
  };
}

/** A photo as the API gives it to other domains (id, title, alt text, thumbnail) as a tile. */
export function photoTile(photo: {
  id: string;
  title: string;
  alt_text?: string;
  thumbnail_url: string | null;
}): PhotoTile {
  return {
    id: photo.id,
    title: photo.title === '' ? 'Zonder titel' : photo.title,
    alt: photo.alt_text ?? photo.title,
    thumbnailUrl: photo.thumbnail_url,
  };
}
