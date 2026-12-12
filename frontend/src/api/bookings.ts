import { z } from 'zod';
import { api } from './http';

/**
 * Bookings (/api/aanmeldingen, right `aanmeldingen`). A trip leader only gets the bookings of their own departures and
 * may not change them (`can_edit`); the server checks every right and every status change, the SPA only hides what
 * the user may not do.
 */

export const BOOKINGS_PAGE_SIZE = 50;

export const bookingStatuses = ['nieuw', 'bevestigd', 'aanbetaald', 'betaald', 'geannuleerd'] as const;
export type BookingStatus = (typeof bookingStatuses)[number];

const statusOptionSchema = z.object({ value: z.enum(bookingStatuses), label: z.string() });

const bookingPersonSchema = z.object({
  id: z.uuid(),
  name: z.string(),
  email: z.string(),
  mobile: z.string(),
  city: z.string(),
  anonymized: z.boolean(),
});

const bookingTripSchema = z.object({
  id: z.uuid(),
  title: z.string(),
  code: z.string().nullable(),
  departure_date: z.string(),
});

export const bookingSummarySchema = z.object({
  id: z.uuid(),
  reference: z.string(),
  status: z.enum(bookingStatuses),
  status_label: z.string(),
  created_at: z.string(),
  person: bookingPersonSchema.nullable(),
  trip: bookingTripSchema.nullable(),
});

export type BookingSummary = z.infer<typeof bookingSummarySchema>;

export const bookingPageSchema = z.object({
  items: z.array(bookingSummarySchema),
  page: z.number().int(),
  pages: z.number().int(),
  total: z.number().int(),
  counts: z.array(statusOptionSchema.extend({ total: z.number().int() })),
});

export type BookingPage = z.infer<typeof bookingPageSchema>;

const bookingEventSchema = z.object({
  id: z.uuid(),
  from_status: z.enum(bookingStatuses).nullable(),
  to_status: z.enum(bookingStatuses).nullable(),
  note: z.string(),
  actor_name: z.string().nullable(),
  created_at: z.string(),
});

const bookingChargeSchema = z.object({
  id: z.uuid(),
  kind: z.string(),
  label: z.string(),
  description: z.string(),
  amount_cents: z.number().int(),
  removed: z.boolean(),
});

export const bookingSchema = bookingSummarySchema.extend({
  source: z.string(),
  source_label: z.string(),
  travel_with: z.string(),
  earlier_trip: z.boolean(),
  credit_card: z.boolean(),
  driver_interest: z.boolean(),
  driver_before: z.boolean(),
  driver_when: z.string(),
  payment_choice: z.string(),
  price_cents: z.number().int(),
  deposit_cents: z.number().int(),
  consent_at: z.string(),
  confirmed_at: z.string().nullable(),
  cancelled_at: z.string().nullable(),
  cancel_reason: z.string().nullable(),
  anonymized: z.boolean(),
  /** Office data (history, costs, payment choice) is in the answer; false for a trip leader. */
  internal: z.boolean(),
  can_edit: z.boolean(),
  next_statuses: z.array(statusOptionSchema),
  events: z.array(bookingEventSchema),
  charges: z.array(bookingChargeSchema),
});

export type Booking = z.infer<typeof bookingSchema>;

export const bookingResponseSchema = z.object({ data: bookingSchema });

export interface BookingFilter {
  status: BookingStatus | '';
  trip: string;
  search: string;
  page: number;
}

export async function listBookings(filter: BookingFilter): Promise<BookingPage> {
  const query = new URLSearchParams({ pagina: String(filter.page) });
  if (filter.status !== '') query.set('status', filter.status);
  if (filter.trip !== '') query.set('reis', filter.trip);
  if (filter.search.trim() !== '') query.set('zoek', filter.search.trim());
  return api.request(`/api/aanmeldingen?${query.toString()}`, { schema: bookingPageSchema });
}

export async function getBooking(id: string): Promise<Booking> {
  return (await api.request(`/api/aanmeldingen/${id}`, { schema: bookingResponseSchema })).data;
}

/** `from` is the status the user saw: the server answers 409 when someone else changed it in the meantime. */
export async function changeBookingStatus(
  id: string,
  change: { from: BookingStatus; to: BookingStatus; note: string },
): Promise<Booking> {
  const path = `/api/aanmeldingen/${id}/status`;
  return (await api.request(path, { method: 'POST', body: change, schema: bookingResponseSchema })).data;
}

export async function addBookingNote(id: string, note: string): Promise<Booking> {
  const path = `/api/aanmeldingen/${id}/notities`;
  return (await api.request(path, { method: 'POST', body: { note }, schema: bookingResponseSchema })).data;
}

/** A departure to enter a booking for (today or later). `places_left` is null without a capacity. */
export const bookableTripSchema = z.object({
  id: z.uuid(),
  title: z.string(),
  code: z.string().nullable(),
  departure_date: z.string(),
  booked: z.number().int(),
  places_left: z.number().int().nullable(),
  full: z.boolean(),
});

export type BookableTrip = z.infer<typeof bookableTripSchema>;

export const bookableTripsSchema = z.object({ items: z.array(bookableTripSchema) });

export async function listBookableTrips(): Promise<BookableTrip[]> {
  return (await api.request('/api/aanmeldingen/reizen', { schema: bookableTripsSchema })).items;
}

export const manualSources = [
  { value: 'telefoon', label: 'Telefonisch' },
  { value: 'papier', label: 'Papieren formulier' },
  { value: 'mail', label: 'Per e-mail' },
  { value: 'persoonlijk', label: 'Persoonlijk' },
] as const;

/** Body of POST /api/aanmeldingen: the fields of the booking form; the server checks every rule again. */
export interface NewBooking {
  trip_id: string;
  source: string;
  note: string;
  allow_existing: boolean;
  gender: string;
  first_names: string;
  call_name: string;
  last_name: string;
  email: string;
  mobile: string;
  phone: string;
  street: string;
  postal_code: string;
  city: string;
  occupation: string;
  /** Sealed blocks: identity, emergency number, church, particulars, parent or guardian. */
  blocks: Record<string, string>;
  consent_religion: boolean;
  consent_health: boolean;
  consent_guardian: boolean;
  travel_with: string;
  earlier_trip: string;
  credit_card: string;
  driver_interest: string;
  driver_before: string;
  driver_when: string;
  payment_choice: string;
  consent: boolean;
}

const yes = (value: string): boolean => value === 'ja';

/** Enters a booking by hand; 409 when the trip is full or the person already has a booking for it. */
export async function createBooking(input: NewBooking): Promise<Booking> {
  const { blocks, earlier_trip, credit_card, driver_interest, driver_before, ...rest } = input;
  const body = {
    ...rest,
    ...blocks,
    earlier_trip: yes(earlier_trip),
    credit_card: yes(credit_card),
    driver_interest: yes(driver_interest),
    driver_before: yes(driver_before),
  };
  return (await api.request('/api/aanmeldingen', { method: 'POST', body, schema: bookingResponseSchema })).data;
}
