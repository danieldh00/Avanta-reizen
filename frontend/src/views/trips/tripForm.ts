import type { TripDetail, TripInput, TripSummary } from '@/api/trips';

// The form of a trip: texts as typed, whole numbers as text (so the server can name a wrong value), amounts in cents
// from MoneyInput, an empty guide or date as ''. `changedFields` sends only what differs from the loaded trip.

export interface TripForm {
  title: string;
  slug: string;
  trip_code: string;
  tagline: string;
  summary: string;
  body_html: string;
  departure_date: string;
  offer_until: string;
  duration_label: string;
  duration_days: string;
  price_cents: number | null;
  old_price_cents: number | null;
  extra_costs_cents: number | null;
  deposit_cents: number | null;
  price_note: string;
  status_label: string;
  capacity: string;
  guaranteed: boolean;
  fully_booked: boolean;
  is_new: boolean;
  published: boolean;
  guide_id: string;
  gallery_title: string;
  gallery_subtitle: string;
  category_ids: string[];
}

/** An empty form, for a new trip. */
export function emptyTripForm(): TripForm {
  return {
    title: '',
    slug: '',
    trip_code: '',
    tagline: '',
    summary: '',
    body_html: '',
    departure_date: '',
    offer_until: '',
    duration_label: '',
    duration_days: '',
    price_cents: null,
    old_price_cents: null,
    extra_costs_cents: null,
    deposit_cents: null,
    price_note: '',
    status_label: '',
    capacity: '',
    guaranteed: false,
    fully_booked: false,
    is_new: false,
    published: false,
    guide_id: '',
    gallery_title: '',
    gallery_subtitle: '',
    category_ids: [],
  };
}

/** The form filled from a loaded trip. */
export function tripForm(trip: TripDetail): TripForm {
  return {
    title: trip.title,
    slug: trip.slug,
    trip_code: trip.trip_code ?? '',
    tagline: trip.tagline,
    summary: trip.summary,
    body_html: trip.body_html,
    departure_date: trip.departure_date,
    offer_until: trip.offer_until ?? '',
    duration_label: trip.duration_label,
    duration_days: trip.duration_days === null ? '' : String(trip.duration_days),
    price_cents: trip.price_cents,
    old_price_cents: trip.old_price_cents,
    extra_costs_cents: trip.extra_costs_cents,
    deposit_cents: trip.deposit_cents,
    price_note: trip.price_note,
    status_label: trip.status_label,
    capacity: trip.capacity === null ? '' : String(trip.capacity),
    guaranteed: trip.guaranteed,
    fully_booked: trip.fully_booked,
    is_new: trip.is_new,
    published: trip.published,
    guide_id: trip.guide?.id ?? '',
    gallery_title: trip.gallery_title,
    gallery_subtitle: trip.gallery_subtitle,
    category_ids: trip.categories.map((category) => category.id),
  };
}

/** A whole number from text: '' is null, digits a number, anything else stays text for the server to refuse. */
function wholeNumber(text: string): number | string | null {
  const trimmed = text.trim();
  if (trimmed === '') return null;
  return /^\d+$/.test(trimmed) ? Number(trimmed) : trimmed;
}

/** The form as API values. */
export function tripInput(form: TripForm): TripInput {
  return {
    ...form,
    title: form.title.trim(),
    slug: form.slug.trim(),
    trip_code: form.trip_code.trim(),
    tagline: form.tagline.trim(),
    summary: form.summary.trim(),
    body_html: form.body_html.trim(),
    duration_label: form.duration_label.trim(),
    price_note: form.price_note.trim(),
    status_label: form.status_label.trim(),
    gallery_title: form.gallery_title.trim(),
    gallery_subtitle: form.gallery_subtitle.trim(),
    offer_until: form.offer_until === '' ? null : form.offer_until,
    duration_days: wholeNumber(form.duration_days),
    capacity: wholeNumber(form.capacity),
    guide_id: form.guide_id === '' ? null : form.guide_id,
    category_ids: [...form.category_ids],
  };
}

const sameValue = (left: unknown, right: unknown): boolean =>
  Array.isArray(left) && Array.isArray(right)
    ? [...(left as string[])].sort().join() === [...(right as string[])].sort().join()
    : left === right;

/** Only the fields of `form` that differ from the trip the form was filled from. */
export function changedFields(form: TripForm, loaded: TripDetail): Partial<TripInput> {
  const next = tripInput(form);
  const before = tripInput(tripForm(loaded));
  const changed: Record<string, unknown> = {};
  for (const key of Object.keys(next) as (keyof TripInput)[]) {
    if (!sameValue(next[key], before[key])) changed[key] = next[key];
  }
  return changed;
}

/** The amounts of a trip with the name on the form. */
export const AMOUNT_FIELDS = [
  { key: 'price_cents', label: 'Prijs' },
  { key: 'old_price_cents', label: 'Oude prijs' },
  { key: 'extra_costs_cents', label: 'Extra kosten' },
  { key: 'deposit_cents', label: 'Aanbetaling' },
] as const;

/** Which amounts hold text that is no amount (see MoneyInput, v-model:invalid). */
export type InvalidAmounts = Record<(typeof AMOUNT_FIELDS)[number]['key'], boolean>;

export const noInvalidAmounts = (): InvalidAmounts => ({
  price_cents: false,
  old_price_cents: false,
  extra_costs_cents: false,
  deposit_cents: false,
});

/** How full a trip is: "12 van 15 plaatsen bezet", or only the bookings when the number of places is not set. */
export function placesText(trip: Pick<TripSummary, 'booked' | 'capacity'>): string {
  if (trip.capacity !== null) return `${String(trip.booked)} van ${String(trip.capacity)} plaatsen bezet`;
  return trip.booked === 1 ? '1 aanmelding' : `${String(trip.booked)} aanmeldingen`;
}
