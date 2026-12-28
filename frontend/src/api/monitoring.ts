import { z } from 'zod';
import { api } from './http';

/**
 * Beheer > Systeem and Beheer > Logboek (right "systeem"): the software, the last round of the monitoring, the
 * incidents and the log book. The server sends no configuration details, addresses or personal data: log lines are
 * scrubbed before they are stored.
 */

export const checkStateSchema = z.enum(['ok', 'warn', 'error', 'uit']);

const checkSchema = z.object({
  key: z.string(),
  label: z.string(),
  state: checkStateSchema,
  message: z.string(),
});

const roundSchema = z.object({
  checked_at: z.string(),
  // No round for a while: the background work stands still, so the states below are old.
  outdated: z.boolean(),
  checks: z.array(checkSchema),
});

export const incidentSchema = z.object({
  id: z.uuid(),
  check: z.string(),
  severity: z.enum(['warn', 'error']),
  message: z.string(),
  opened_at: z.string(),
  closed_at: z.string().nullable(),
});

const incidentsSchema = z.object({
  open: z.array(incidentSchema),
  closed: z.array(incidentSchema),
});

const systemSchema = z.object({
  version: z.string().nullable(),
  environment: z.string(),
  php: z.string(),
  laravel: z.string(),
  database: z.string().nullable(),
  last_migration: z.string().nullable(),
  monitoring: roundSchema.nullable(),
  incidents: incidentsSchema,
});

const testAlertSchema = z.object({ message: z.string() });

const checkResultSchema = z.object({
  monitoring: roundSchema,
  incidents: incidentsSchema,
});

export const logLineSchema = z.object({
  id: z.uuid(),
  logged_at: z.string(),
  level: z.string(),
  message: z.string(),
  exception: z.string().nullable(),
  location: z.string().nullable(),
});

const logPageSchema = z.object({
  data: z.array(logLineSchema),
  meta: z.object({ page: z.number().int(), per_page: z.number().int(), total: z.number().int() }),
});

export type CheckState = z.infer<typeof checkStateSchema>;
export type MonitorCheck = z.infer<typeof checkSchema>;
export type Incident = z.infer<typeof incidentSchema>;
export type SystemState = z.infer<typeof systemSchema>;
export type CheckRound = z.infer<typeof checkResultSchema>;
export type LogLine = z.infer<typeof logLineSchema>;
export type LogPage = z.infer<typeof logPageSchema>;

/** Level filter of the log book: "waarschuwing" shows warnings and errors, "fout" only errors. */
export type LogLevel = 'waarschuwing' | 'fout';

export interface LogFilter {
  level: LogLevel;
  search: string;
}

/** Software, last monitoring round and incidents. */
export async function getSystem(): Promise<SystemState> {
  return api.request('/api/systeem', { schema: systemSchema });
}

/** Run every check now; gives the new round and the incidents after it. */
export async function runChecks(): Promise<CheckRound> {
  return api.request('/api/systeem/bewaking', { method: 'POST', schema: checkResultSchema });
}

/** Send a test alert through every channel that is set; gives one sentence with the outcome per channel. */
export async function sendTestAlert(): Promise<string> {
  const answer = await api.request('/api/systeem/testmelding', { method: 'POST', schema: testAlertSchema });
  return answer.message;
}

/** One page (50 lines) of the log book, newest first. */
export async function getLogBook(filter: LogFilter, page: number): Promise<LogPage> {
  const query = new URLSearchParams({ niveau: filter.level, pagina: String(page) });
  const search = filter.search.trim();
  if (search !== '') query.set('zoek', search);
  return api.request(`/api/logboek?${query.toString()}`, { schema: logPageSchema });
}
