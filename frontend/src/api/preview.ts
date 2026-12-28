import { z } from 'zod/mini';
import { api } from './http';

/** A temporary address on the public site that shows a page or post with its concept (half an hour, no login needed). */
export const previewSchema = z.object({ path: z.string().check(z.regex(/^\/voorbeeld\/[A-Za-z0-9]+\/$/)) });

async function previewPath(base: string, id: string): Promise<string> {
  const url = `${base}/${encodeURIComponent(id)}/voorbeeld`;
  return (await api.request(url, { method: 'POST', schema: previewSchema })).path;
}

export const previewPage = (id: string): Promise<string> => previewPath('/api/paginas', id);
export const previewPost = (id: string): Promise<string> => previewPath('/api/blog', id);
