import { z } from 'zod/mini';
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

export interface ClientErrorReport {
  name: string;
  message: string;
  route: string | null;
  source: 'vue' | 'window' | 'promise';
}

/**
 * POST /api/client-errors: report an error that no screen caught (204). A 401 must not send the user to the login
 * screen, so the unauthorized handler stays out of it.
 */
export async function reportClientError(report: ClientErrorReport): Promise<void> {
  await api.request('/api/client-errors', {
    method: 'POST',
    body: report,
    schema: z.undefined(),
    handleUnauthorized: false,
  });
}
