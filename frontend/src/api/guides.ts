import { z } from 'zod/mini';
import { api } from './http';

/**
 * Reisleiders (right "reizen"): the profiles for /reisleider/<slug>/ on the site, with a portrait and a second photo
 * from the library and a gallery in a fixed order. A new guide starts offline. An empty text is '' (never null).
 */

const photoSchema = z.object({
  id: z.string(),
  title: z.string(),
  alt_text: z.string(),
  thumbnail_url: z.nullable(z.string()),
});

const guideSummarySchema = z.object({
  id: z.string(),
  slug: z.string(),
  name: z.string(),
  surname: z.string(),
  published: z.boolean(),
  sort_order: z.int(),
  portrait: z.nullable(photoSchema),
});

const guideDetailSchema = z.extend(guideSummarySchema, {
  city: z.string(),
  since: z.string(),
  quote: z.string(),
  intro: z.string(),
  body_html: z.string(),
  header: z.nullable(photoSchema),
  gallery_title: z.string(),
  gallery_subtitle: z.string(),
  gallery: z.array(photoSchema),
  updated_at: z.string(),
});

const guideListSchema = z.object({ items: z.array(guideSummarySchema) });

export type GuidePhotoRef = z.infer<typeof photoSchema>;
export type GuideSummary = z.infer<typeof guideSummarySchema>;
export type GuideDetail = z.infer<typeof guideDetailSchema>;

/** The fields of the profile form; `sort_order` is a number, or the raw text so the server can name the error. */
export interface GuideInput {
  name: string;
  surname: string;
  slug: string;
  city: string;
  since: string;
  quote: string;
  intro: string;
  /** Formatted text (HTML from the RichTextEditor); the server cleans it. */
  body_html: string;
  gallery_title: string;
  gallery_subtitle: string;
  published: boolean;
  sort_order: number | string;
}

/** The single photos of a guide, by their name in the API. */
export type GuidePhotoKind = 'portret' | 'kopfoto';

/** The most photos in a gallery; the server checks the same. */
export const GALLERY_MAX = 40;

const BASE = '/api/reisleiders';
const path = (id: string, suffix = '') => `${BASE}/${encodeURIComponent(id)}${suffix}`;

/** All guides (a few dozen) in the order of the site; `search` looks in first and last name. */
export async function listGuides(search = ''): Promise<GuideSummary[]> {
  const query = search === '' ? '' : `?${new URLSearchParams({ zoek: search }).toString()}`;
  return (await api.request(`${BASE}${query}`, { schema: guideListSchema })).items;
}

export function getGuide(id: string): Promise<GuideDetail> {
  return api.request(path(id), { schema: guideDetailSchema });
}

/** A new guide from a first name and, optionally, an address; the server makes the address from the name. */
export function createGuide(input: { name: string; slug: string }): Promise<GuideDetail> {
  return api.request(BASE, { method: 'POST', body: input, schema: guideDetailSchema });
}

/** `seen` is the `updated_at` on screen: when someone else changed the record since then, the server answers 409. */
export function updateGuide(id: string, input: Partial<GuideInput>, seen: string): Promise<GuideDetail> {
  return api.request(path(id), {
    method: 'PATCH',
    body: { ...input, seen_updated_at: seen },
    schema: guideDetailSchema,
  });
}

/** Sets the portrait or the second photo (an id of a ready library photo) or removes it (null). */
export function setGuidePhoto(
  id: string,
  kind: GuidePhotoKind,
  mediaId: string | null,
  seen: string,
): Promise<GuideDetail> {
  return api.request(path(id, `/foto/${kind}`), {
    method: 'PUT',
    body: { media_id: mediaId, seen_updated_at: seen },
    schema: guideDetailSchema,
  });
}

/** Replaces the gallery with these library photos, in this order. */
export function setGuideGallery(id: string, mediaIds: string[], seen: string): Promise<GuideDetail> {
  return api.request(path(id, '/galerij'), {
    method: 'PUT',
    body: { media_ids: mediaIds, seen_updated_at: seen },
    schema: guideDetailSchema,
  });
}

export function deleteGuide(id: string): Promise<void> {
  return api.request(path(id), { method: 'DELETE', schema: z.undefined() });
}
