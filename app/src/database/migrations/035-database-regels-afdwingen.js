// @ts-check
/**
 * Migratie 35: de database dwingt regels af die tot nu toe alleen in de code stonden (technische audit T01, T04, T06).
 * Staat deze migratie op main, dan verandert hij nooit meer; een wijziging is een nieuwe migratie.
 */

/** De statussen van een aanmelding (gelijk aan `bookings_status_check`). */
const BOOKING_STATUSES = "'nieuw', 'bevestigd', 'aanbetaald', 'betaald', 'geannuleerd'";

/**
 * De regels: tabel, naam van de constraint en de voorwaarde. Een geanonimiseerde aanmelding of persoon heeft een leeg
 * geslacht; bedragen mogen leeg zijn (onbekend) maar niet negatief.
 * @type {[string, string, string][]}
 */
const CHECKS = [
  ['bookings', 'bookings_gender_check', "gender IN ('', 'man', 'vrouw')"],
  ['bookings', 'bookings_payment_choice_check', "payment_choice IN ('aanbetaling', 'totaal')"],
  ['bookings', 'bookings_price_cents_check', 'price_cents IS NULL OR price_cents >= 0'],
  ['persons', 'persons_gender_check', "gender IN ('', 'man', 'vrouw')"],
  ['booking_events', 'booking_events_from_status_check', `from_status IS NULL OR from_status IN (${BOOKING_STATUSES})`],
  ['booking_events', 'booking_events_to_status_check', `to_status IS NULL OR to_status IN (${BOOKING_STATUSES})`],
  ['trip_categories', 'trip_categories_kind_check', "kind IN ('type', 'bestemming', 'overig')"],
  ['trips', 'trips_price_cents_check', 'price_cents IS NULL OR price_cents >= 0'],
  ['trips', 'trips_old_price_cents_check', 'old_price_cents IS NULL OR old_price_cents >= 0'],
  ['trips', 'trips_extra_costs_cents_check', 'extra_costs_cents IS NULL OR extra_costs_cents >= 0'],
  ['trips', 'trips_deposit_cents_check', 'deposit_cents IS NULL OR deposit_cents >= 0'],
];

/**
 * SQL voor één regel. De constraint geldt direct voor elke nieuwe en gewijzigde rij (NOT VALID); daarna worden de
 * bestaande rijen gecontroleerd. Staat er onverhoopt een oude rij die niet voldoet, dan blijft de constraint staan
 * zonder die controle en volgt een waarschuwing, zodat de app altijd kan starten.
 * @param {[string, string, string]} check Tabel, naam en voorwaarde (vaste tekst uit `CHECKS`).
 * @returns {string} SQL.
 */
function checkSql([table, name, condition]) {
  return `
      ALTER TABLE ${table} ADD CONSTRAINT ${name} CHECK (${condition}) NOT VALID;
      DO $$ BEGIN
        ALTER TABLE ${table} VALIDATE CONSTRAINT ${name};
      EXCEPTION WHEN check_violation THEN
        RAISE WARNING 'migratie 35: bestaande rijen in % voldoen niet aan %; de regel geldt alleen voor nieuwe en gewijzigde rijen', '${table}', '${name}';
      END $$;`;
}

module.exports = {
  id: 35,
  name: 'Database: regels afdwingen',
  sql: `
      -- T01: een reis heeft hoogstens één reisleider (besluit van 23-11-2026). De code schrijft al één rij per reis; van
      -- een oude reis met meer rijen blijft de eerste staan (zelfde volgorde als de lijsten: sort_order, guide_id).
      DELETE FROM trip_guides tg
       WHERE EXISTS (SELECT 1 FROM trip_guides other
                      WHERE other.trip_id = tg.trip_id
                        AND (other.sort_order, other.guide_id) < (tg.sort_order, tg.guide_id));
      CREATE UNIQUE INDEX trip_guides_trip_key ON trip_guides (trip_id);

      -- T04: 'recente activiteit' op het overzicht leest de nieuwste statuswijzigingen; zonder deze index sorteert
      -- PostgreSQL daarvoor de hele tabel.
      CREATE INDEX booking_events_recent_idx ON booking_events (created_at DESC, id DESC);

      -- T06: vaste keuzes en bedragen.
      ${CHECKS.map(checkSql).join('\n')}
    `,
};
