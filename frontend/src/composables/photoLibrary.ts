import { listMedia } from '@/api/media';
import type { PhotoTile } from '@/components';

/**
 * Searches the photo library for a photo picker (PhotoField, PhotoListField): the first page of matches, ready
 * photos only, as tiles. A photo without title is named "Zonder titel".
 */
export async function loadLibraryTiles(search: string): Promise<PhotoTile[]> {
  const page = await listMedia(search, 1);
  return page.items
    .filter((photo) => photo.status === 'ready')
    .map((photo) => ({
      id: photo.id,
      title: photo.title === '' ? 'Zonder titel' : photo.title,
      alt: photo.alt_text,
      thumbnailUrl: photo.thumbnail_url,
    }));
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
