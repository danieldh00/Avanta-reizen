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
 * Parses what a person typed as euros ("1.245,50", "1245.5", "€ 12") into cents. Returns null for empty input and
 * NaN for input that is not an amount, so the caller can tell "nothing" from "wrong".
 */
export function parseEuroToCents(input: string): number | null {
  const cleaned = input.replace(/[€\s]/g, '');
  if (cleaned === '') return null;
  // A comma is the decimal sign in Dutch; dots are then thousands separators. Without a comma a single dot followed
  // by one or two digits is read as a decimal point (someone typing "12.5").
  let normalised: string;
  if (cleaned.includes(',')) normalised = cleaned.replace(/\./g, '').replace(',', '.');
  else if (/^\d+\.\d{1,2}$/.test(cleaned)) normalised = cleaned;
  else normalised = cleaned.replace(/\./g, '');
  if (!/^-?\d+(\.\d{1,2})?$/.test(normalised)) return Number.NaN;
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
