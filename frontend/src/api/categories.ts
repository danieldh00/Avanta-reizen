import { z } from 'zod';
import { api } from './http';

/**
 * Reistypes en landen (right "reizen"): travel types, destinations (all countries of the world, with ISO code) and
 * other categories. A category can get a photo from the library, and a duplicate can be merged into another one of
 * the same kind; its photos move along.
 */

export const CATEGORY_KINDS = ['type', 'bestemming', 'overig'] as const;
const kindSchema = z.enum(CATEGORY_KINDS);

const categorySummarySchema = z.object({
  id: z.string(),
  slug: z.string(),
  name: z.string(),
  kind: kindSchema,
  iso_code: z.string().nullable(),
  sort_order: z.number().int(),
  show_on_home: z.boolean(),
  photo_count: z.number().int(),
});

const categoryDetailSchema = categorySummarySchema.extend({
  icon: z.string(),
  intro: z.string(),
  body_html: z.string(),
  image: z.object({ id: z.string(), title: z.string(), thumbnail_url: z.string().nullable() }).nullable(),
  updated_at: z.string(),
});

const categoryListSchema = z.object({ items: z.array(categorySummarySchema) });

export type CategoryKind = z.infer<typeof kindSchema>;
export type CategorySummary = z.infer<typeof categorySummarySchema>;
export type CategoryDetail = z.infer<typeof categoryDetailSchema>;

/** The fields of the form; `sort_order` is a number, or the raw text so the server can name the error. */
export interface CategoryInput {
  name: string;
  slug: string;
  kind: CategoryKind | '';
  icon: string;
  intro: string;
  /** Formatted text (HTML from the RichTextEditor); the server cleans it. */
  body_html: string;
  sort_order: number | string;
  show_on_home: boolean;
}

/** The names of the kinds on screen. */
export const KIND_LABELS: Record<CategoryKind, string> = { type: 'Reistype', bestemming: 'Land', overig: 'Overig' };

/** The icons a travel type can get; the server accepts the same set. */
export const CATEGORY_ICONS = [
  'avanta-vervoer',
  'hostel',
  'jeugd',
  'jongeren',
  'kamperen',
  'ov',
  'plusreis',
  'verre-reizen',
  'vliegreis',
  'wintersport',
] as const;

const BASE = '/api/reistypes-en-landen';
const path = (id: string, suffix = '') => `${BASE}/${encodeURIComponent(id)}${suffix}`;

/** All categories (about 300) on kind, order and name; the screen filters on kind and text itself. */
export async function listCategories(): Promise<CategorySummary[]> {
  return (await api.request(BASE, { schema: categoryListSchema })).items;
}

export function getCategory(id: string): Promise<CategoryDetail> {
  return api.request(path(id), { schema: categoryDetailSchema });
}

export function createCategory(input: CategoryInput): Promise<CategoryDetail> {
  return api.request(BASE, { method: 'POST', body: input, schema: categoryDetailSchema });
}

export function updateCategory(id: string, input: Partial<CategoryInput>): Promise<CategoryDetail> {
  return api.request(path(id), { method: 'PATCH', body: input, schema: categoryDetailSchema });
}

/** Sets the photo (an id of a ready photo from the library) or removes it (null). */
export function setCategoryImage(id: string, mediaId: string | null): Promise<CategoryDetail> {
  return api.request(path(id, '/foto'), { method: 'PUT', body: { media_id: mediaId }, schema: categoryDetailSchema });
}

/** Merges the category into `targetId` (same kind) and answers with the target. */
export function mergeCategory(id: string, targetId: string): Promise<CategoryDetail> {
  return api.request(path(id, '/samenvoegen'), {
    method: 'POST',
    body: { target_id: targetId },
    schema: categoryDetailSchema,
  });
}

export function deleteCategory(id: string): Promise<void> {
  return api.request(path(id), { method: 'DELETE', schema: z.undefined() });
}
