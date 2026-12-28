import { z } from 'zod/mini';
import { ApiError } from './errors';
import { api } from './http';

/**
 * Traveller account (/api/reiziger): its own cookie, apart from the CRM session. A 401 here never sends the visitor to
 * the CRM login: the traveller screens handle it themselves (`handleUnauthorized: false`). Links by e-mail carry the
 * token after the `#`; the screens read it and remove it from the address bar.
 */

const messageSchema = z.object({ message: z.string() });
const meSchema = z.object({
  email: z.string(),
  created_at: z.string(),
  step_up_until: z.nullable(z.string()),
});
const tripSchema = z.object({
  reference: z.string(),
  trip_title: z.string(),
  trip_code: z.nullable(z.string()),
  trip_path: z.nullable(z.string()),
  departure_date: z.nullable(z.string()),
  status: z.string(),
  status_label: z.string(),
  payment: z.string(),
  payment_choice: z.string(),
  price_cents: z.nullable(z.int()),
  total_cents: z.nullable(z.int()),
  paid_cents: z.nullable(z.int()),
  balance_cents: z.nullable(z.int()),
  booked_at: z.string(),
});
export const travellerTripsSchema = z.object({ items: z.array(tripSchema) });
export const travellerMeSchema = meSchema;

export type TravellerMe = z.infer<typeof meSchema>;
export type TravellerTrip = z.infer<typeof tripSchema>;

const BASE = '/api/reiziger';
const options = { handleUnauthorized: false } as const;

let unauthorizedHandler: (() => void) | null = null;

/** Sets what happens when a call inside the account finds that the session has ended (set by the layout). */
export function onTravellerUnauthorized(handler: (() => void) | null): void {
  unauthorizedHandler = handler;
}

/** A call that needs the session: a 401 means it ended while a screen was open. */
async function withSession<Answer>(call: Promise<Answer>): Promise<Answer> {
  try {
    return await call;
  } catch (caught) {
    if (caught instanceof ApiError && caught.status === 401) unauthorizedHandler?.();
    throw caught;
  }
}

async function post(path: string, body?: unknown): Promise<string> {
  const request = { method: 'POST', schema: messageSchema, ...options } as const;
  return (await api.request(`${BASE}${path}`, body === undefined ? request : { ...request, body })).message;
}

/** The logged-in traveller, or null when there is no (valid) session. */
export async function getTravellerMe(): Promise<TravellerMe | null> {
  try {
    return await api.request(`${BASE}/ik`, { schema: meSchema, ...options });
  } catch (caught) {
    if (caught instanceof ApiError && caught.status === 401) return null;
    throw caught;
  }
}

export const registerTraveller = (input: { email: string; password: string; password_confirmation: string }) =>
  post('/registreren', input);
export const confirmTraveller = (input: { token: string; password: string }) => post('/bevestigen', input);
export const loginTraveller = (input: { email: string; password: string }) => post('/inloggen', input);
export const logoutTraveller = () => post('/uitloggen');
export const forgotTravellerPassword = (email: string) => post('/wachtwoord-vergeten', { email });
export const resetTravellerPassword = (input: { token: string; password: string; password_confirmation: string }) =>
  post('/wachtwoord-herstellen', input);
export const requestTravellerCode = () => withSession(post('/code'));

/** Checks the code by e-mail; answers the moment until which sensitive actions are open. */
export async function checkTravellerCode(code: string): Promise<string> {
  const answer = await withSession(
    api.request(`${BASE}/code/controleren`, {
      method: 'POST',
      body: { code },
      schema: z.object({ message: z.string(), step_up_until: z.nullable(z.string()) }),
      ...options,
    }),
  );
  return answer.step_up_until ?? '';
}

export async function changeTravellerPassword(input: {
  current_password: string;
  password: string;
  password_confirmation: string;
}): Promise<string> {
  const request = { method: 'PUT', body: input, schema: messageSchema, ...options } as const;
  return (await withSession(api.request(`${BASE}/wachtwoord`, request))).message;
}

export function listTravellerTrips(): Promise<z.infer<typeof travellerTripsSchema>> {
  return withSession(api.request(`${BASE}/reizen`, { schema: travellerTripsSchema, ...options }));
}

/** Address of the Excel file with the account data; only works after the code by e-mail. */
export const travellerExportUrl = `${BASE}/gegevens.xlsx`;
