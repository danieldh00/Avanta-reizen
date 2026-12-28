/**
 * Formatting for the screens: money is stored in cents (integer, ADR 0005) and shown as Dutch euros; times are stored
 * in UTC and shown in Europe/Amsterdam.
 */
const TIME_ZONE = 'Europe/Amsterdam';

const amountFormat = new Intl.NumberFormat('nl-NL', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const dateFormat = new Intl.DateTimeFormat('nl-NL', {
  timeZone: TIME_ZONE,
  day: 'numeric',
  month: 'short',
  year: 'numeric',
});
const dateTimeFormat = new Intl.DateTimeFormat('nl-NL', {
  timeZone: TIME_ZONE,
  day: 'numeric',
  month: 'short',
  year: 'numeric',
  hour: '2-digit',
  minute: '2-digit',
});

/** Cents as an amount without currency sign, for example 124500 → "1.245,00". */
export function formatAmount(cents: number): string {
  return amountFormat.format(cents / 100);
}

/** Cents as euros with sign, for example 124500 → "€ 1.245,00". */
export function formatEuro(cents: number): string {
  return `€ ${formatAmount(cents)}`;
}

/**
 * Parses what a person typed as euros ("1.245,50", "1245.5", "-12.50", "€ 12", "1.799,-") into cents. Returns null for
 * empty input and NaN for input that is not an amount, so the caller can tell "nothing" from "wrong".
 */
export function parseEuroToCents(input: string): number | null {
  // The typographic minus counts as a minus; ",-" and ",--" behind an amount mean whole euros.
  const cleaned = input
    .replace(/[€\s]/g, '')
    .replace(/^\u2212/, '-')
    .replace(/(?<=\d),[-\u2013\u2014]{1,2}$/, '');
  if (cleaned === '') return null;
  // A comma is the decimal sign in Dutch and dots separate thousands, but only in groups of three. A single dot
  // followed by one or two digits is a decimal point (someone typing "12.5"). Anything else is wrong, never a guess.
  const isDecimalPoint = /^-?\d+\.\d{1,2}$/.test(cleaned);
  if (!isDecimalPoint && !/^-?(\d+|\d{1,3}(\.\d{3})+)(,\d{1,2})?$/.test(cleaned)) return Number.NaN;
  const normalised = isDecimalPoint ? cleaned : cleaned.replace(/\./g, '').replace(',', '.');
  return Math.round(Number(normalised) * 100);
}

/** An ISO timestamp (UTC) as a date in Amsterdam, for example "11 jul 2027". */
export function formatDate(iso: string): string {
  return dateFormat.format(new Date(iso));
}

/** An ISO timestamp (UTC) as date and time in Amsterdam. */
export function formatDateTime(iso: string): string {
  return dateTimeFormat.format(new Date(iso));
}

/** What DateInput gives for a date that is only partly filled in; no API accepts it as a date. */
export const INCOMPLETE_DATE = 'onvolledig';
