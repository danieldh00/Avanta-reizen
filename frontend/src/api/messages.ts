import { z } from 'zod';
import { api } from './http';

/**
 * Messages from the contact form (/api/berichten, right `berichten`): list with search and a filter per status, one
 * message, handle with a note, reopen and delete. The server checks every right.
 */

export const MESSAGES_PAGE_SIZE = 50;

export const messageStatuses = ['nieuw', 'afgehandeld'] as const;
export type MessageStatus = (typeof messageStatuses)[number];

const messageTripSchema = z.object({
  id: z.uuid(),
  title: z.string(),
  code: z.string().nullable(),
  departure_date: z.string(),
});

export const messageSummarySchema = z.object({
  id: z.uuid(),
  name: z.string(),
  email: z.string(),
  subject: z.string(),
  status: z.enum(messageStatuses),
  status_label: z.string(),
  created_at: z.string(),
  trip: messageTripSchema.nullable(),
});

export type MessageSummary = z.infer<typeof messageSummarySchema>;

export const messagePageSchema = z.object({
  items: z.array(messageSummarySchema),
  page: z.number().int(),
  pages: z.number().int(),
  total: z.number().int(),
  counts: z.array(z.object({ value: z.enum(messageStatuses), label: z.string(), total: z.number().int() })),
});

export type MessagePage = z.infer<typeof messagePageSchema>;

export const messageSchema = messageSummarySchema.extend({
  phone: z.string(),
  message: z.string(),
  consent_at: z.string(),
  handled_at: z.string().nullable(),
  handled_by_name: z.string().nullable(),
  note: z.string(),
});

export type ContactMessage = z.infer<typeof messageSchema>;

export const messageResponseSchema = z.object({ data: messageSchema });

export interface MessageFilter {
  status: MessageStatus | '';
  search: string;
  page: number;
}

export async function listMessages(filter: MessageFilter): Promise<MessagePage> {
  const query = new URLSearchParams({ pagina: String(filter.page) });
  if (filter.status !== '') query.set('status', filter.status);
  if (filter.search.trim() !== '') query.set('zoek', filter.search.trim());
  return api.request(`/api/berichten?${query.toString()}`, { schema: messagePageSchema });
}

export async function getMessage(id: string): Promise<ContactMessage> {
  return (await api.request(`/api/berichten/${id}`, { schema: messageResponseSchema })).data;
}

/** 409 when someone else handled the message in the meantime. */
export async function handleMessage(id: string, note: string): Promise<ContactMessage> {
  const path = `/api/berichten/${id}/afhandelen`;
  return (await api.request(path, { method: 'POST', body: { note }, schema: messageResponseSchema })).data;
}

export async function reopenMessage(id: string): Promise<ContactMessage> {
  const path = `/api/berichten/${id}/heropenen`;
  return (await api.request(path, { method: 'POST', schema: messageResponseSchema })).data;
}

export async function deleteMessage(id: string): Promise<void> {
  await api.request(`/api/berichten/${id}`, { method: 'DELETE', schema: z.undefined() });
}
