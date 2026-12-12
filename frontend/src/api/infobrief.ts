import { z } from 'zod/mini';
import { api } from './http';

/**
 * Infobrief (/api/infobrieven, right `infobrief`): the mailing to the participants of one departure. A draft can be
 * changed; sending asks for confirmation and runs in the background. The overview is an Excel file (.xlsx).
 */

export const infobriefStatuses = ['concept', 'verzenden', 'verzonden'] as const;
export type InfobriefStatus = (typeof infobriefStatuses)[number];

const summarySchema = z.object({
  id: z.uuid(),
  trip_id: z.uuid(),
  trip_title: z.string(),
  trip_code: z.nullable(z.string()),
  departure_date: z.nullable(z.string()),
  title: z.string(),
  status: z.enum(infobriefStatuses),
  status_label: z.string(),
  counts: z.object({
    sent: z.int(),
    waiting: z.int(),
    failed: z.int(),
    uncertain: z.int(),
    skipped: z.int(),
  }),
  send_started_at: z.nullable(z.string()),
  send_finished_at: z.nullable(z.string()),
  updated_at: z.string(),
});

export const infobriefListSchema = z.object({ items: z.array(summarySchema) });

export const infobriefSchema = z.extend(summarySchema, {
  subject: z.string(),
  body_html: z.string(),
  include_new: z.boolean(),
  include_guardians: z.boolean(),
  too_many: z.boolean(),
  recipient_counts: z.nullable(
    z.object({ total: z.int(), participants: z.int(), guardians: z.int(), skipped: z.int() }),
  ),
  recipients: z.array(
    z.object({
      name: z.string(),
      role: z.enum(['deelnemer', 'ouder_voogd']),
      status: z.string(),
      status_label: z.string(),
      note: z.string(),
      sent_at: z.nullable(z.string()),
    }),
  ),
});

const tripsSchema = z.object({
  items: z.array(
    z.object({ id: z.uuid(), title: z.string(), code: z.nullable(z.string()), departure_date: z.string() }),
  ),
});
const messageSchema = z.object({ message: z.string() });

export type InfobriefSummary = z.infer<typeof summarySchema>;
export type InfobriefList = z.infer<typeof infobriefListSchema>;
export type Infobrief = z.infer<typeof infobriefSchema>;
export type InfobriefTrip = z.infer<typeof tripsSchema>['items'][number];

/** The editable fields of a draft. */
export interface InfobriefInput {
  subject: string;
  body_html: string;
  include_new: boolean;
  include_guardians: boolean;
}

const BASE = '/api/infobrieven';
const path = (id: string, suffix = '') => `${BASE}/${encodeURIComponent(id)}${suffix}`;

export function listInfobriefs(): Promise<InfobriefList> {
  return api.request(BASE, { schema: infobriefListSchema });
}

/** The departures an infobrief can be written for (today and later). */
export async function listInfobriefTrips(): Promise<InfobriefTrip[]> {
  return (await api.request(`${BASE}/reizen`, { schema: tripsSchema })).items;
}

export function getInfobrief(id: string): Promise<Infobrief> {
  return api.request(path(id), { schema: infobriefSchema });
}

export function createInfobrief(input: { trip_id: string; subject: string }): Promise<Infobrief> {
  return api.request(BASE, { method: 'POST', body: input, schema: infobriefSchema });
}

export function saveInfobrief(id: string, input: InfobriefInput): Promise<Infobrief> {
  return api.request(path(id), { method: 'PATCH', body: input, schema: infobriefSchema });
}

export async function deleteInfobrief(id: string): Promise<void> {
  await api.request(path(id), { method: 'DELETE', schema: messageSchema });
}

/** A test mail to the address of the user; answers the message to show. */
export async function sendInfobriefTest(id: string): Promise<string> {
  return (await api.request(path(id, '/testmail'), { method: 'POST', schema: messageSchema })).message;
}

/** Starts the mailing; the server needs `confirm`. */
export async function sendInfobrief(id: string): Promise<string> {
  return (await api.request(path(id, '/verzenden'), { method: 'POST', body: { confirm: true }, schema: messageSchema }))
    .message;
}

/** Tries again for what failed or never left. */
export async function retryInfobrief(id: string): Promise<string> {
  return (await api.request(path(id, '/opnieuw'), { method: 'POST', schema: messageSchema })).message;
}

/** Address of the sending overview as an Excel file; the browser downloads it with the session. */
export function infobriefOverviewUrl(id: string): string {
  return `${path(id)}.xlsx`;
}
