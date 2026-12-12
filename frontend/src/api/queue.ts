import { z } from 'zod';
import { api } from './http';

/**
 * Beheer > Wachtrij (right "systeem"): waiting and failed background jobs. The server never sends a job's content
 * or e-mail addresses, only its name, time and the first line of the error.
 */

export const failedJobSchema = z.object({
  id: z.uuid(),
  job: z.string(),
  queue: z.string(),
  failed_at: z.string(),
  error: z.string(),
});

const queueSchema = z.object({
  waiting: z.number().int(),
  failed: z.number().int(),
  failed_jobs: z.array(failedJobSchema),
});

export type FailedJob = z.infer<typeof failedJobSchema>;
export type QueueState = z.infer<typeof queueSchema>;

/** The counts and the most recent failed jobs, newest first. */
export async function getQueue(): Promise<QueueState> {
  return api.request('/api/wachtrij', { schema: queueSchema });
}

/** Put a failed job back on the queue (204). */
export async function retryFailedJob(id: string): Promise<void> {
  await api.request(`/api/wachtrij/mislukt/${encodeURIComponent(id)}/opnieuw`, {
    method: 'POST',
    schema: z.undefined(),
  });
}

/** Remove a failed job for good (204). */
export async function forgetFailedJob(id: string): Promise<void> {
  await api.request(`/api/wachtrij/mislukt/${encodeURIComponent(id)}`, { method: 'DELETE', schema: z.undefined() });
}
