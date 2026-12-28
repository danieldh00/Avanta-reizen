import { z } from 'zod';
import { tripOptionsSchema, type TripOption } from './bookings';
import { api } from './http';

/**
 * Payments (/api/betalingen, right `betalingen`): the overview with its views and Excel export, the page of one
 * booking, registering a payment and adding or removing an amount. Every change carries the `version` of the lines
 * the screen showed: when someone else changed them meanwhile the server answers 409. Amounts are cents.
 */

export const PAYMENTS_PAGE_SIZE = 50;

export const paymentViews = ['open', 'te-laat', 'teveel', 'geannuleerd', 'alles'] as const;
export type PaymentView = (typeof paymentViews)[number];

export const paymentMethods = ['bank', 'ideal', 'contant', 'correctie'] as const;
export type PaymentMethod = (typeof paymentMethods)[number];

/** The kinds of amount office may add by hand. */
export const manualChargeKinds = ['korting', 'annulering', 'overig'] as const;
export type ManualChargeKind = (typeof manualChargeKinds)[number];

const tripSchema = z.object({
  id: z.uuid(),
  title: z.string(),
  code: z.string().nullable(),
  departure_date: z.string(),
});

export const paymentSummarySchema = z.object({
  total_cents: z.number().int(),
  paid_cents: z.number().int(),
  balance_cents: z.number().int(),
  deposit_required_cents: z.number().int(),
  deposit_open_cents: z.number().int(),
  deposit_due_on: z.string(),
  balance_due_on: z.string().nullable(),
  /** False: no line says what the trip costs, so nothing is asked yet. */
  priced: z.boolean(),
  state: z.enum(['geen', 'open', 'aanbetaald', 'betaald', 'teveel']),
  state_label: z.string(),
  overdue: z.enum(['', 'aanbetaling', 'restant']),
});

export type PaymentSummary = z.infer<typeof paymentSummarySchema>;

export const paymentRowSchema = z.object({
  id: z.uuid(),
  reference: z.string(),
  status: z.string(),
  status_label: z.string(),
  person_name: z.string(),
  trip: tripSchema.nullable(),
  summary: paymentSummarySchema,
});

export type PaymentRow = z.infer<typeof paymentRowSchema>;

export const paymentPageSchema = z.object({
  items: z.array(paymentRowSchema),
  page: z.number().int(),
  pages: z.number().int(),
  total: z.number().int(),
  outstanding_cents: z.number().int(),
  truncated: z.boolean(),
  views: z.array(z.object({ value: z.enum(paymentViews), label: z.string() })),
});

export type PaymentPage = z.infer<typeof paymentPageSchema>;

const chargeSchema = z.object({
  id: z.uuid(),
  kind: z.string(),
  kind_label: z.string(),
  description: z.string(),
  amount_cents: z.number().int(),
  created_at: z.string(),
  created_by_name: z.string().nullable(),
});

const paymentLineSchema = z.object({
  id: z.uuid(),
  amount_cents: z.number().int(),
  method: z.enum(paymentMethods),
  method_label: z.string(),
  received_on: z.string(),
  note: z.string(),
  online: z.boolean(),
  created_at: z.string(),
  created_by_name: z.string().nullable(),
});

const onlinePaymentSchema = z.object({
  id: z.uuid(),
  kind: z.enum(['aanbetaling', 'restant']),
  amount_cents: z.number().int(),
  status: z.enum(['open', 'pending', 'authorized', 'paid', 'canceled', 'expired', 'failed']),
  status_label: z.string(),
  created_at: z.string(),
  paid_at: z.string().nullable(),
});

export const bookingPaymentsSchema = z.object({
  booking: z.object({
    id: z.uuid(),
    reference: z.string(),
    status: z.string(),
    status_label: z.string(),
    created_at: z.string(),
    person: z
      .object({
        id: z.uuid(),
        name: z.string(),
        email: z.string(),
        mobile: z.string(),
        city: z.string(),
        anonymized: z.boolean(),
      })
      .nullable(),
    trip: tripSchema.nullable(),
    payment_choice: z.string(),
    anonymized: z.boolean(),
  }),
  summary: paymentSummarySchema,
  status_warning: z.string(),
  version: z.string(),
  charges: z.array(chargeSchema),
  removed_charges: z.array(
    chargeSchema.extend({ removed_at: z.string().nullable(), removed_by_name: z.string().nullable() }),
  ),
  reminders: z.object({
    can_send: z.boolean(),
    items: z.array(
      z.object({
        id: z.uuid(),
        kind: z.enum(['aanbetaling', 'restant']),
        trigger: z.enum(['handmatig', 'automatisch']),
        created_at: z.string(),
        created_by_name: z.string().nullable(),
      }),
    ),
  }),
  online: z.object({
    enabled: z.boolean(),
    pay_link: z.string(),
    payments: z.array(onlinePaymentSchema),
  }),
  payments: z.array(paymentLineSchema),
});

export type BookingPayments = z.infer<typeof bookingPaymentsSchema>;

export const bookingPaymentsResponseSchema = z.object({ data: bookingPaymentsSchema });

export interface PaymentFilter {
  view: PaymentView;
  /** Id of a departure, or '' for all trips. */
  trip: string;
  page: number;
}

export interface NewPayment {
  amount_cents: number;
  method: PaymentMethod;
  received_on: string;
  note: string;
}

export interface NewCharge {
  kind: ManualChargeKind;
  amount_cents: number;
  description: string;
}

function query(view: PaymentView, trip: string): URLSearchParams {
  const params = new URLSearchParams({ weergave: view });
  if (trip !== '') params.set('reis', trip);
  return params;
}

export async function listPayments(filter: PaymentFilter): Promise<PaymentPage> {
  const params = query(filter.view, filter.trip);
  params.set('pagina', String(filter.page));
  return api.request(`/api/betalingen?${params.toString()}`, { schema: paymentPageSchema });
}

/** The Excel file with the same selection as the overview. */
export const paymentsExportUrl = (view: PaymentView, trip = ''): string =>
  `/api/betalingen/overzicht.xlsx?${query(view, trip).toString()}`;

/** The departures with bookings, for the trip filter. */
export async function listPaymentTrips(): Promise<TripOption[]> {
  return (await api.request('/api/betalingen/vertrekken', { schema: tripOptionsSchema })).items;
}

export async function getBookingPayments(bookingId: string): Promise<BookingPayments> {
  return (await api.request(`/api/betalingen/${bookingId}`, { schema: bookingPaymentsResponseSchema })).data;
}

export async function registerPayment(
  bookingId: string,
  payment: NewPayment,
  version: string,
): Promise<BookingPayments> {
  const path = `/api/betalingen/${bookingId}/betalingen`;
  return (
    await api.request(path, { method: 'POST', body: { ...payment, version }, schema: bookingPaymentsResponseSchema })
  ).data;
}

export async function addCharge(bookingId: string, charge: NewCharge, version: string): Promise<BookingPayments> {
  const path = `/api/betalingen/${bookingId}/bedragen`;
  return (
    await api.request(path, { method: 'POST', body: { ...charge, version }, schema: bookingPaymentsResponseSchema })
  ).data;
}

export async function removeCharge(bookingId: string, chargeId: string, version: string): Promise<BookingPayments> {
  const path = `/api/betalingen/${bookingId}/bedragen/${chargeId}`;
  return (await api.request(path, { method: 'DELETE', body: { version }, schema: bookingPaymentsResponseSchema })).data;
}

/** Sends a payment reminder for the open term (no version: it does not change the lines). */
export async function sendPaymentReminder(bookingId: string): Promise<BookingPayments> {
  const path = `/api/betalingen/${bookingId}/herinnering`;
  return (await api.request(path, { method: 'POST', body: {}, schema: bookingPaymentsResponseSchema })).data;
}
