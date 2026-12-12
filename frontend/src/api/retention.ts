import { z } from 'zod';
import { api } from './http';

/**
 * Instellingen > Bewaartermijnen (right "systeem"): per rule what a round would clean up now, the last rounds, and a
 * round by hand. Only counts: never which records.
 */

const countSchema = z.object({ key: z.string(), label: z.string(), count: z.number().int() });

export const retentionRunSchema = z.object({
  id: z.uuid(),
  trigger: z.enum(['schedule', 'manual']),
  started_at: z.string(),
  finished_at: z.string().nullable(),
  failed: z.boolean(),
  total: z.number().int(),
  counts: z.array(countSchema),
});

const overviewSchema = z.object({
  enabled: z.boolean(),
  rules: z.array(countSchema),
  runs: z.array(retentionRunSchema),
});

export type RetentionRun = z.infer<typeof retentionRunSchema>;
export type RetentionOverview = z.infer<typeof overviewSchema>;

/** The preview per rule and the most recent rounds. */
export async function getRetention(): Promise<RetentionOverview> {
  return api.request('/api/bewaartermijnen', { schema: overviewSchema });
}

/** Run a round now; a round that is already running answers 409 with a Dutch message. */
export async function runRetention(): Promise<RetentionRun> {
  return (
    await api.request('/api/bewaartermijnen/opschonen', {
      method: 'POST',
      schema: z.object({ run: retentionRunSchema }),
    })
  ).run;
}
