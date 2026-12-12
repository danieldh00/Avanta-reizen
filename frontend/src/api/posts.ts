import { z } from 'zod';
import { blockSchema } from './blocks';
import { api } from './http';

/**
 * Blog (right "content"): the posts at /<adres>/ on the site, in blocks like the pages. Every change of the content goes
 * to the concept first (with the `draft_version` the screen loaded; 409 when someone else changed it meanwhile);
 * publishing makes the concept the live post and a new version. A post date in the future schedules the post.
 */

const photoSchema = z.object({
  id: z.string(),
  title: z.string(),
  alt_text: z.string(),
  thumbnail_url: z.string().nullable(),
});

const postSummarySchema = z.object({
  id: z.string(),
  slug: z.string(),
  title: z.string(),
  published: z.boolean(),
  scheduled: z.boolean(),
  featured: z.boolean(),
  has_draft: z.boolean(),
  post_date: z.string().nullable(),
  updated_at: z.string(),
});

export const postStateSchema = z.object({
  title: z.string(),
  intro: z.string(),
  excerpt: z.string(),
  image_media_id: z.string().nullable(),
  seo_title: z.string(),
  seo_description: z.string(),
  /** ISO moment, or null: the moment of publishing. */
  post_date: z.string().nullable(),
  blocks: z.array(blockSchema),
});

export const postDetailSchema = postSummarySchema.extend({
  can_go_online: z.boolean(),
  draft_version: z.number().int(),
  term_ids: z.array(z.string()),
  state: postStateSchema,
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
  term_choices: z.array(z.object({ id: z.string(), kind: z.string(), name: z.string() })),
});

export const postListSchema = z.object({
  items: z.array(postSummarySchema),
  page: z.number().int(),
  pages: z.number().int(),
  total: z.number().int(),
});

export type PostSummary = z.infer<typeof postSummarySchema>;
export type PostDetail = z.infer<typeof postDetailSchema>;
export type PostList = z.infer<typeof postListSchema>;

/** The state as the form sends it: the post date as local time in Amsterdam (`2027-03-01T09:30`) or ''. */
export type PostStateInput = Omit<z.infer<typeof postStateSchema>, 'post_date'> & { post_date: string };

/** Posts per page of the list; the server uses the same. */
export const POSTS_PAGE_SIZE = 50;

export type PostStatus = 'alle' | 'online' | 'ingepland' | 'offline' | 'concept';

const BASE = '/api/blog';
const path = (id: string, suffix = '') => `${BASE}/${encodeURIComponent(id)}${suffix}`;

/** One page of posts, newest first; `status` filters online, scheduled, offline or with an open concept. */
export function listPosts(filter: { search: string; status: PostStatus; page: number }): Promise<PostList> {
  const query = new URLSearchParams({ status: filter.status, pagina: String(filter.page) });
  if (filter.search !== '') query.set('zoek', filter.search);
  return api.request(`${BASE}?${query.toString()}`, { schema: postListSchema });
}

export function getPost(id: string): Promise<PostDetail> {
  return api.request(path(id), { schema: postDetailSchema });
}

export function createPost(input: { title: string; slug: string }): Promise<PostDetail> {
  return api.request(BASE, { method: 'POST', body: input, schema: postDetailSchema });
}

export function savePostDraft(id: string, version: number, state: PostStateInput): Promise<PostDetail> {
  return api.request(path(id, '/concept'), {
    method: 'PUT',
    body: { ...state, draft_version: version },
    schema: postDetailSchema,
  });
}

export function discardPostDraft(id: string, version: number): Promise<PostDetail> {
  return api.request(path(id, '/concept'), {
    method: 'DELETE',
    body: { draft_version: version },
    schema: postDetailSchema,
  });
}

export function publishPost(id: string, version: number, note: string): Promise<PostDetail> {
  return api.request(path(id, '/publiceren'), {
    method: 'POST',
    body: { draft_version: version, note },
    schema: postDetailSchema,
  });
}

export function restorePostRevision(id: string, revisionId: string, version: number): Promise<PostDetail> {
  return api.request(path(id, `/versies/${encodeURIComponent(revisionId)}/terugzetten`), {
    method: 'POST',
    body: { draft_version: version },
    schema: postDetailSchema,
  });
}

export function changePostSlug(id: string, slug: string): Promise<PostDetail> {
  return api.request(path(id, '/adres'), { method: 'PATCH', body: { slug }, schema: postDetailSchema });
}

/** Categories and tags (all of them, replaced) and/or featured. */
export function setPostDetails(id: string, details: { term_ids?: string[]; featured?: boolean }): Promise<PostDetail> {
  return api.request(path(id, '/kenmerken'), { method: 'PATCH', body: details, schema: postDetailSchema });
}

export function setPostOnline(id: string, online: boolean): Promise<PostDetail> {
  return api.request(path(id, '/online'), { method: 'PATCH', body: { online }, schema: postDetailSchema });
}

export function deletePost(id: string): Promise<void> {
  return api.request(path(id), { method: 'DELETE', schema: z.undefined() });
}
