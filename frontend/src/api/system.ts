import { z } from 'zod';
import { api } from './http';

export const statusSchema = z.object({
  name: z.string(),
  version: z.string(),
});

export type Status = z.infer<typeof statusSchema>;

/** GET /api/status: name and version of the API (public). */
export function getStatus(signal?: AbortSignal): Promise<Status> {
  return api.request('/api/status', signal === undefined ? { schema: statusSchema } : { schema: statusSchema, signal });
}
