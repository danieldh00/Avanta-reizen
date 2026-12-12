import { z } from 'zod';
import { blockSchema } from './blocks';
import { api } from './http';

/**
 * Pagina's (right "content"): the pages of the site in blocks. Every change of the content goes to the concept first
 * (with the `draft_version` the screen loaded; 409 when someone else changed it meanwhile); publishing makes the concept
 * the live page and a new version. A new address moves the page with its subpages and leaves 301s.
 */

const photoSchema = z.object({
  id: z.string(),
  title: z.string(),
  alt_text: z.string(),
  thumbnail_url: z.string().nullable(),
});

const pageSummarySchema = z.object({
  id: z.string(),
  path: z.string(),
  title: z.string(),
  published: z.boolean(),
  has_draft: z.boolean(),
  updated_at: z.string(),
});

export const pageStateSchema = z.object({
  title: z.string(),
  pretitle: z.string(),
  intro: z.string(),
  image_media_id: z.string().nullable(),
  seo_title: z.string(),
  seo_description: z.string(),
  blocks: z.array(blockSchema),
});

export const pageDetailSchema = pageSummarySchema.extend({
  homepage: z.boolean(),
  slug: z.string(),
  parent_path: z.string().nullable(),
  can_go_online: z.boolean(),
  draft_version: z.number().int(),
  state: pageStateSchema,
  photos: z.record(z.string(), photoSchema),
  revisions: z.array(
    z.object({
      id: z.string(),
      version: z.number().int(),
      note: z.string(),
      published_by: z.string().nullable(),
      published_at: z.string(),
    }),
  ),
});

export const pageListSchema = z.object({ items: z.array(pageSummarySchema) });

export type PageSummary = z.infer<typeof pageSummarySchema>;
export type PageDetail = z.infer<typeof pageDetailSchema>;
export type PageState = z.infer<typeof pageStateSchema>;
export type PagePhoto = z.infer<typeof photoSchema>;

const BASE = '/api/paginas';
const path = (id: string, suffix = '') => `${BASE}/${encodeURIComponent(id)}${suffix}`;

/** All pages ordered by address; `search` looks in address and title. */
export async function listPages(search = ''): Promise<PageSummary[]> {
  const query = search === '' ? '' : `?${new URLSearchParams({ zoek: search }).toString()}`;
  return (await api.request(`${BASE}${query}`, { schema: pageListSchema })).items;
}

export function getPage(id: string): Promise<PageDetail> {
  return api.request(path(id), { schema: pageDetailSchema });
}

/** A new page, offline: under `parent_id` (or at the top), or the homepage. */
export function createPage(input: {
  title: string;
  slug: string;
  parent_id: string | null;
  homepage: boolean;
}): Promise<PageDetail> {
  return api.request(BASE, { method: 'POST', body: input, schema: pageDetailSchema });
}

export function savePageDraft(id: string, version: number, state: PageState): Promise<PageDetail> {
  return api.request(path(id, '/concept'), {
    method: 'PUT',
    body: { ...state, draft_version: version },
    schema: pageDetailSchema,
  });
}

export function discardPageDraft(id: string, version: number): Promise<PageDetail> {
  return api.request(path(id, '/concept'), {
    method: 'DELETE',
    body: { draft_version: version },
    schema: pageDetailSchema,
  });
}

export function publishPage(id: string, version: number, note: string): Promise<PageDetail> {
  return api.request(path(id, '/publiceren'), {
    method: 'POST',
    body: { draft_version: version, note },
    schema: pageDetailSchema,
  });
}

/** Makes a published version the concept again. */
export function restorePageRevision(id: string, revisionId: string, version: number): Promise<PageDetail> {
  return api.request(path(id, `/versies/${encodeURIComponent(revisionId)}/terugzetten`), {
    method: 'POST',
    body: { draft_version: version },
    schema: pageDetailSchema,
  });
}

/** A new address: `slug` under `parent_id` (null = at the top). */
export function movePage(id: string, slug: string, parentId: string | null): Promise<PageDetail> {
  return api.request(path(id, '/adres'), {
    method: 'PATCH',
    body: { slug, parent_id: parentId },
    schema: pageDetailSchema,
  });
}

export function setPageOnline(id: string, online: boolean): Promise<PageDetail> {
  return api.request(path(id, '/online'), { method: 'PATCH', body: { online }, schema: pageDetailSchema });
}

export function deletePage(id: string): Promise<void> {
  return api.request(path(id), { method: 'DELETE', schema: z.undefined() });
}
