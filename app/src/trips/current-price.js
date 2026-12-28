// @ts-check
/**
 * De prijs die vandaag geldt. Is de laatste dag van een aanbieding voorbij, dan geldt vanzelf weer de oude prijs en is de
 * aanbieding weg (besluit Daniël 28-12-2026). Zonder oude prijs verdwijnt alleen de tekst van de aanbieding. De site, het
 * aanmeldformulier en een aanmelding door kantoor gebruiken deze regel; het bewerkscherm toont de velden zoals ingevuld.
 * Dezelfde regel voor de nieuwe stack: `backend/app/Domains/Trips/CurrentPrice.php`.
 */
const { isoDate } = require('../site/format');
const { localDay } = require('../shared/dates');

/**
 * Een reis met de prijs van vandaag.
 * @template {{price_cents: (number|null), old_price_cents: (number|null), offer_until: any}} T
 * @param {T} trip Reis uit de database.
 * @param {string} [today] Vandaag (jjjj-mm-dd, Nederlandse tijd).
 * @returns {T} De reis; een kopie als de aanbieding voorbij is.
 */
function withCurrentPrice(trip, today = localDay(new Date())) {
  if (!trip.offer_until || isoDate(trip.offer_until) >= today) return trip;
  return { ...trip, price_cents: trip.old_price_cents ?? trip.price_cents, old_price_cents: null, offer_until: null };
}

module.exports = { withCurrentPrice };
