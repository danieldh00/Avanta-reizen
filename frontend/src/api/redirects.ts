import { z } from 'zod/mini';
import { api } from './http';

/**
 * Redirects of the public site and its 404 log (right "content"): an old address that leads to a new one, and the
 * addresses that were asked for and not found, to turn into a redirect.
 */

const idPath = (base: string, id: string) => `${base}/${encodeURIComponent(id)}`;

export const redirectSchema = z.object({
  id: z.string(),
  from_path: z.string(),
  to_url: z.string(),
  status: z.int(),
  note: z.string(),
  hits: z.int(),
  last_hit_at: z.nullable(z.string()),
  updated_at: z.string(),
});
export const redirectListSchema = z.object({ data: z.array(redirectSchema), total: z.int() });
export const notFoundEntrySchema = z.object({
  id: z.string(),
  path: z.string(),
  hits: z.int(),
  referrer_host: z.string(),
  first_seen_at: z.string(),
  last_seen_at: z.string(),
});
export const notFoundListSchema = z.object({ data: z.array(notFoundEntrySchema) });

export type Redirect = z.infer<typeof redirectSchema>;
export type NotFoundEntry = z.infer<typeof notFoundEntrySchema>;
export interface RedirectInput {
  from_path: string;
  to_url: string;
  status: number;
  note: string;
}

const REDIRECTS = '/api/doorverwijzingen';
const NOT_FOUND = '/api/niet-gevonden';

export function listRedirects(): Promise<z.infer<typeof redirectListSchema>> {
  return api.request(REDIRECTS, { schema: redirectListSchema });
}
export function getRedirect(id: string): Promise<Redirect> {
  return api.request(idPath(REDIRECTS, id), { schema: redirectSchema });
}
export function createRedirect(input: RedirectInput): Promise<Redirect> {
  return api.request(REDIRECTS, { method: 'POST', body: input, schema: redirectSchema });
}
export function updateRedirect(id: string, input: Partial<RedirectInput>): Promise<Redirect> {
  return api.request(idPath(REDIRECTS, id), { method: 'PATCH', body: input, schema: redirectSchema });
}
export function deleteRedirect(id: string): Promise<void> {
  return api.request(idPath(REDIRECTS, id), { method: 'DELETE', schema: z.undefined() });
}
export function listNotFound(): Promise<z.infer<typeof notFoundListSchema>> {
  return api.request(NOT_FOUND, { schema: notFoundListSchema });
}
export function ignoreNotFound(id: string): Promise<void> {
  return api.request(idPath(NOT_FOUND, id), { method: 'DELETE', schema: z.undefined() });
}
