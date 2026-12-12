import { z } from 'zod';
import { api } from './http';

/**
 * Beheer > Servertaken (right "systeem"): the fixed command for the Proxmox host and the tasks with their state. A
 * task is done by the server (host script) or ticked off by hand.
 */

export const hostTasksSchema = z.object({
  command: z.string(),
  checked_at: z.string().nullable(),
  pending: z.number().int(),
  tasks: z.array(
    z.object({
      id: z.string(),
      title: z.string(),
      description: z.string(),
      added_at: z.string(),
      done: z.boolean(),
      done_by: z.enum(['server', 'handmatig']).nullable(),
      done_at: z.string().nullable(),
    }),
  ),
});

export type HostTasks = z.infer<typeof hostTasksSchema>;
export type HostTask = HostTasks['tasks'][number];

/** GET /api/beheer/servertaken */
export function getHostTasks(): Promise<HostTasks> {
  return api.request('/api/beheer/servertaken', { schema: hostTasksSchema });
}

/** PATCH /api/beheer/servertaken/{id}: tick off by hand (`done` true) or open again; answers with the whole list. */
export function markHostTask(id: string, done: boolean): Promise<HostTasks> {
  return api.request(`/api/beheer/servertaken/${encodeURIComponent(id)}`, {
    method: 'PATCH',
    body: { done },
    schema: hostTasksSchema,
  });
}
