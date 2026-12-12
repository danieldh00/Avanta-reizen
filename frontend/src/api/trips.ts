import { z } from 'zod';
import { api } from './http';
import { CATEGORY_KINDS } from './categories';

/**
 * Reizen (right "reizen"): one trip is one departure, shown at /reis/<slug>/ on the site. Amounts are in cents, dates
 * are YYYY-MM-DD, an empty text is '' (never null). A published trip has exactly one guide; the server checks that.
 */

const photoSchema = z.object({
  id: z.string(),
  title: z.string(),
  alt_text: z.string(),
  thumbnail_url: z.string().nullable(),
});

const tripSummarySchema = z.object({
  id: z.string(),
  slug: z.string(),
  title: z.string(),
  trip_code: z.string().nullable(),
  departure_date: z.string(),
  price_cents: z.number().int().nullable(),
  capacity: z.number().int().nullable(),
  fully_booked: z.boolean(),
  published: z.boolean(),
  guide: z.object({ id: z.string(), name: z.string() }).nullable(),
});

const tripDetailSchema = tripSummarySchema.extend({
  tagline: z.string(),
  summary: z.string(),
  body_html: z.string(),
  duration_label: z.string(),
  duration_days: z.number().int().nullable(),
  old_price_cents: z.number().int().nullable(),
  offer_until: z.string().nullable(),
  extra_costs_cents: z.number().int().nullable(),
  deposit_cents: z.number().int().nullable(),
  price_note: z.string(),
  status_label: z.string(),
  guaranteed: z.boolean(),
  is_new: z.boolean(),
  categories: z.array(z.object({ id: z.string(), name: z.string(), kind: z.enum(CATEGORY_KINDS) })),
  hero: photoSchema.nullable(),
  card: photoSchema.nullable(),
  gallery_title: z.string(),
  gallery_subtitle: z.string(),
  gallery: z.array(photoSchema),
  updated_at: z.string(),
});

const countsSchema = z.object({
  komend: z.number().int(),
  voorbij: z.number().int(),
  concept: z.number().int(),
  alle: z.number().int(),
});

const tripPageSchema = z.object({
  items: z.array(tripSummarySchema),
  page: z.number().int(),
  pages: z.number().int(),
  total: z.number().int(),
  counts: countsSchema,
});

export type TripSummary = z.infer<typeof tripSummarySchema>;
export type TripDetail = z.infer<typeof tripDetailSchema>;
export type TripPage = z.infer<typeof tripPageSchema>;
export type TripStatus = keyof z.infer<typeof countsSchema>;

/** The fields of the trip form, by their name in the API. */
export interface TripInput {
  title: string;
  slug: string;
  trip_code: string;
  tagline: string;
  summary: string;
  /** Formatted text (HTML from the RichTextEditor); the server cleans it. */
  body_html: string;
  departure_date: string;
  offer_until: string | null;
  duration_label: string;
  duration_days: number | string | null;
  price_cents: number | null;
  old_price_cents: number | null;
  extra_costs_cents: number | null;
  deposit_cents: number | null;
  price_note: string;
  status_label: string;
  capacity: number | string | null;
  guaranteed: boolean;
  fully_booked: boolean;
  is_new: boolean;
  published: boolean;
  guide_id: string | null;
  gallery_title: string;
  gallery_subtitle: string;
  category_ids: string[];
}

/** The single photos of a trip, by their name in the API. */
export type TripPhotoKind = 'kop' | 'kaart';

/** Trips per page and the most photos in a gallery; the server uses the same. */
export const TRIPS_PAGE_SIZE = 50;
export const TRIP_GALLERY_MAX = 40;

const BASE = '/api/reizen';
const path = (id: string, suffix = '') => `${BASE}/${encodeURIComponent(id)}${suffix}`;

/** One page of trips with a status filter and a search on title and trip code, plus the counts per status. */
export function listTrips(options: { search: string; status: TripStatus; page: number }): Promise<TripPage> {
  const query = new URLSearchParams({ status: options.status, pagina: String(options.page) });
  if (options.search !== '') query.set('zoek', options.search);
  return api.request(`${BASE}?${query.toString()}`, { schema: tripPageSchema });
}

export function getTrip(id: string): Promise<TripDetail> {
  return api.request(path(id), { schema: tripDetailSchema });
}

/** A new trip (offline) from a title and a departure date; the server takes the capacity from Beheer. */
export function createTrip(input: { title: string; departure_date: string; slug: string }): Promise<TripDetail> {
  return api.request(BASE, { method: 'POST', body: input, schema: tripDetailSchema });
}

export function updateTrip(id: string, input: Partial<TripInput>): Promise<TripDetail> {
  return api.request(path(id), { method: 'PATCH', body: input, schema: tripDetailSchema });
}

/** Sets the header or card photo (an id of a ready library photo) or removes it (null). */
export function setTripPhoto(id: string, kind: TripPhotoKind, mediaId: string | null): Promise<TripDetail> {
  return api.request(path(id, `/foto/${kind}`), {
    method: 'PUT',
    body: { media_id: mediaId },
    schema: tripDetailSchema,
  });
}

/** Replaces the gallery with these library photos, in this order. */
export function setTripGallery(id: string, mediaIds: string[]): Promise<TripDetail> {
  return api.request(path(id, '/galerij'), { method: 'PUT', body: { media_ids: mediaIds }, schema: tripDetailSchema });
}

/** A copy for a new departure: offline, not fully booked, same categories, guide and photos. */
export function copyTrip(id: string, departureDate: string): Promise<TripDetail> {
  return api.request(path(id, '/kopieren'), {
    method: 'POST',
    body: { departure_date: departureDate },
    schema: tripDetailSchema,
  });
}

export function deleteTrip(id: string): Promise<void> {
  return api.request(path(id), { method: 'DELETE', schema: z.undefined() });
}
