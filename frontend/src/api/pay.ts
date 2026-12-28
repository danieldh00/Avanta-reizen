import { z } from 'zod/mini';
import { api } from './http';

/**
 * The payment page of the visitor (/api/public/betalen/{link}, no login: the link from the mail is the proof). The page
 * shows the open term, starting a payment answers with the Mollie checkout address, and the status is read after the
 * visitor comes back from Mollie. Amounts are cents.
 */

export const payPageSchema = z.object({
  reference: z.string(),
  trip_title: z.string(),
  departure_date: z.nullable(z.string()),
  kind: z.string(),
  /** The term as the traveller knows it: Aanbetaling, Restant or Totaalbedrag. */
  kind_label: z.string(),
  amount_cents: z.number(),
  due_on: z.nullable(z.string()),
  can_pay: z.boolean(),
  message: z.string(),
});
export type PayPage = z.infer<typeof payPageSchema>;

const payPageResponseSchema = z.object({ data: payPageSchema });
const startResponseSchema = z.object({ data: z.object({ checkout_url: z.string() }) });
export const payStatusSchema = z.object({
  state: z.nullable(z.string()),
  label: z.nullable(z.string()),
  retry: z.boolean(),
});
export type PayStatus = z.infer<typeof payStatusSchema>;
const statusResponseSchema = z.object({ data: payStatusSchema });

function base(link: string): string {
  return `/api/public/betalen/${encodeURIComponent(link)}`;
}

/** The open term behind the link. A wrong link is a 404 with a readable message. */
export async function getPayPage(link: string): Promise<PayPage> {
  return (await api.request(base(link), { schema: payPageResponseSchema })).data;
}

/** Starts an online payment and returns the address of the Mollie checkout. */
export async function startOnlinePayment(link: string): Promise<string> {
  const response = await api.request(`${base(link)}/start`, {
    method: 'POST',
    body: {},
    schema: startResponseSchema,
  });
  return response.data.checkout_url;
}

/** The state of the last online payment of the booking, asked at Mollie while it is not final. */
export async function getPayStatus(link: string): Promise<PayStatus> {
  return (await api.request(`${base(link)}/status`, { schema: statusResponseSchema })).data;
}
