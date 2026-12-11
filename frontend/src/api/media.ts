import { z } from 'zod';
import { api } from './http';

/**
 * Fotobibliotheek (right "media"): the list with search and pages, one photo with its variants, uploading, changing
 * the texts and deleting. An empty text is '' (never null). A new upload starts as "processing"; the queue makes the WebP variants.
 */

const mediaStatusSchema = z.enum(['processing', 'ready', 'failed']);

const mediaSummarySchema = z.object({
  id: z.string(),
  status: mediaStatusSchema,
  title: z.string(),
  alt_text: z.string(),
  width: z.number().int().nullable(),
  height: z.number().int().nullable(),
  thumbnail_url: z.string().nullable(),
  created_at: z.string(),
});

const mediaDetailSchema = mediaSummarySchema.extend({
  source: z.enum(['upload', 'import']),
  caption: z.string(),
  photographer: z.string(),
  bytes: z.number().int().nullable(),
  variants: z.array(z.object({ width: z.number().int(), url: z.string() })),
  countries: z.array(z.object({ id: z.string(), name: z.string() })),
  updated_at: z.string(),
});

const mediaPageSchema = z.object({
  items: z.array(mediaSummarySchema),
  page: z.number().int(),
  pages: z.number().int(),
  total: z.number().int(),
});

export type MediaStatus = z.infer<typeof mediaStatusSchema>;
export type MediaSummary = z.infer<typeof mediaSummarySchema>;
export type MediaDetail = z.infer<typeof mediaDetailSchema>;
export type MediaPage = z.infer<typeof mediaPageSchema>;
export type MediaTexts = Partial<Record<'title' | 'alt_text' | 'caption' | 'photographer', string>>;
/** A change of a photo: texts and, when sent, the full list of countries on it (destinations only). */
export type MediaChange = MediaTexts & { country_ids?: string[] };

const countryListSchema = z.object({ items: z.array(z.object({ id: z.string(), name: z.string() })) });
export type MediaCountry = z.infer<typeof countryListSchema>['items'][number];

/** The number of photos per page; the server uses the same. */
export const MEDIA_PAGE_SIZE = 48;

/** One page of the library, newest first; `search` looks in title and description. */
export function listMedia(search: string, page: number): Promise<MediaPage> {
  const query = new URLSearchParams({ pagina: String(page) });
  if (search !== '') query.set('zoek', search);
  return api.request(`/api/media?${query.toString()}`, { schema: mediaPageSchema });
}

export function getMedia(id: string): Promise<MediaDetail> {
  return api.request(`/api/media/${encodeURIComponent(id)}`, { schema: mediaDetailSchema });
}

/** Upload one photo (JPEG, PNG or WebP, at most 15 MB); the answer has status "processing". */
export function uploadMedia(file: File): Promise<MediaDetail> {
  const form = new FormData();
  form.append('file', file);
  return api.request('/api/media', { method: 'POST', body: form, schema: mediaDetailSchema });
}

/** All countries a photo can be linked to, sorted by name (needs only the right "media"). */
export async function listMediaCountries(): Promise<MediaCountry[]> {
  return (await api.request('/api/media/landen', { schema: countryListSchema })).items;
}

export function updateMedia(id: string, change: MediaChange): Promise<MediaDetail> {
  return api.request(`/api/media/${encodeURIComponent(id)}`, {
    method: 'PATCH',
    body: change,
    schema: mediaDetailSchema,
  });
}

export function deleteMedia(id: string): Promise<void> {
  return api.request(`/api/media/${encodeURIComponent(id)}`, { method: 'DELETE', schema: z.undefined() });
}
