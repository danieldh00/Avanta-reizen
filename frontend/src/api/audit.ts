import { z } from 'zod';
import { api } from './http';

/**
 * Auditlog (right "gebruikers"): who did what and when, read-only. The list pages by 50, newest first; the export
 * (.xlsx, never CSV) uses the same filters. The log never holds values or personal data, the IP address only shortened.
 */

export const auditEntrySchema = z.object({
  id: z.uuid(),
  occurred_at: z.string(),
  action: z.string(),
  action_label: z.string(),
  actor_id: z.string().nullable(),
  actor_name: z.string().nullable(),
  subject_type: z.string().nullable(),
  subject_label: z.string().nullable(),
  subject_id: z.string().nullable(),
  ip: z.string().nullable(),
  details: z.string(),
});

const auditPageSchema = z.object({
  items: z.array(auditEntrySchema),
  page: z.number().int(),
  pages: z.number().int(),
  page_size: z.number().int(),
  total: z.number().int(),
});

const choiceSchema = z.object({ value: z.string(), label: z.string() });

const auditChoicesSchema = z.object({
  users: z.array(z.object({ id: z.string(), name: z.string() })),
  actions: z.array(choiceSchema),
  subjects: z.array(choiceSchema),
});

export type AuditEntry = z.infer<typeof auditEntrySchema>;
export type AuditPage = z.infer<typeof auditPageSchema>;
export type AuditChoices = z.infer<typeof auditChoicesSchema>;

/** Value of the user filter for entries without a user (system, unknown address, erased user). */
export const SYSTEM_ACTOR = 'systeem';

/** The filters of the screen; an empty string means "all". Dates are calendar days (YYYY-MM-DD) in Amsterdam. */
export interface AuditFilter {
  search: string;
  user: string;
  action: string;
  subject: string;
  from: string;
  to: string;
}

export const EMPTY_AUDIT_FILTER: AuditFilter = { search: '', user: '', action: '', subject: '', from: '', to: '' };

/** The filters as query string, leaving out the empty ones. */
export function auditQuery(filter: AuditFilter, page?: number): string {
  const query = new URLSearchParams();
  const fields: [string, string][] = [
    ['zoek', filter.search.trim()],
    ['gebruiker', filter.user],
    ['actie', filter.action],
    ['soort', filter.subject],
    ['van', filter.from],
    ['tot', filter.to],
  ];
  for (const [name, value] of fields) if (value !== '') query.set(name, value);
  if (page !== undefined && page > 1) query.set('pagina', String(page));
  return query.toString();
}

export async function listAudit(filter: AuditFilter, page: number): Promise<AuditPage> {
  const query = auditQuery(filter, page);
  return api.request(`/api/auditlog${query === '' ? '' : `?${query}`}`, { schema: auditPageSchema });
}

export async function auditChoices(): Promise<AuditChoices> {
  return api.request('/api/auditlog/keuzes', { schema: auditChoicesSchema });
}

/** Address of the Excel export with the same filters; the browser downloads it with the session cookie. */
export function auditExportUrl(filter: AuditFilter): string {
  const query = auditQuery(filter);
  return `/api/auditlog.xlsx${query === '' ? '' : `?${query}`}`;
}
