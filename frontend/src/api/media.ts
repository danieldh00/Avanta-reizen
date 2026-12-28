import { z } from 'zod/mini';
import { api } from './http';

/**
 * Fotobibliotheek (right "media"): the list with search and pages, one photo with its variants, uploading, changing
 * the texts and deleting. An empty text is '' (never null). A new upload starts as "processing"; the queue makes the WebP variants.
 */

const mediaStatusSchema = z.enum(['processing', 'ready', 'failed']);

const mediaSummarySchema = z.object({
  id: z.string(),
  status: mediaStatusSchema,
  /** Why a failed upload could not be processed; '' when unknown or not failed. */
  failure_reason: z.string(),
  title: z.string(),
  alt_text: z.string(),
  width: z.nullable(z.int()),
  height: z.nullable(z.int()),
  thumbnail_url: z.nullable(z.string()),
  created_at: z.string(),
});

const mediaDetailSchema = z.extend(mediaSummarySchema, {
  source: z.enum(['upload', 'import']),
  caption: z.string(),
  photographer: z.string(),
  bytes: z.nullable(z.int()),
  variants: z.array(z.object({ width: z.int(), url: z.string() })),
  countries: z.array(z.object({ id: z.string(), name: z.string() })),
  updated_at: z.string(),
});

const mediaPageSchema = z.object({
  items: z.array(mediaSummarySchema),
  page: z.int(),
  pages: z.int(),
  total: z.int(),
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

/**
 * One page of the library, newest first. `search` looks in title, description and country names; `country` is the id
 * of one country; `readyOnly` leaves out photos that are being processed or failed.
 */
export function listMedia(options: {
  search: string;
  page: number;
  country?: string;
  readyOnly?: boolean;
}): Promise<MediaPage> {
  const query = new URLSearchParams({ pagina: String(options.page) });
  if (options.search !== '') query.set('zoek', options.search);
  if (options.country) query.set('land', options.country);
  if (options.readyOnly) query.set('klaar', '1');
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
