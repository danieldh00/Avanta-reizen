import { z } from 'zod/mini';
import { api } from './http';

/**
 * Search over the CRM (/api/zoeken?q=, any logged-in user): per source the first five hits and whether there are more.
 * The server only searches the sources the user has the right for.
 */

export const searchSchema = z.object({
  q: z.string(),
  too_short: z.boolean(),
  searchable: z.boolean(),
  groups: z.array(
    z.object({
      key: z.string(),
      title: z.string(),
      more: z.boolean(),
      items: z.array(z.object({ id: z.string(), label: z.string(), detail: z.string(), href: z.string() })),
    }),
  ),
});

export type SearchResult = z.infer<typeof searchSchema>;

/** GET /api/zoeken?q=<term> */
export function searchCrm(term: string): Promise<SearchResult> {
  return api.request(`/api/zoeken?q=${encodeURIComponent(term)}`, { schema: searchSchema });
}
