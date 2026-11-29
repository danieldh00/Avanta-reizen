// @ts-check
/**
 * Design-controle, stap 1: vult een verse, lokaal draaiende app met testgegevens zodat elk scherm iets te tonen heeft.
 * Alles gaat via de echte schermen (Playwright), behalve extra CRM-gebruikers per rol en het reizigersaccount, die
 * rechtstreeks in de database komen (mail is lokaal niet ingesteld, dus een bevestigingslink komt nooit aan).
 *
 * Gebruik (app draait al met een database waarin de import is gedaan, nog zonder CRM-gebruikers):
 *   DESIGN_BASE_URL=http://localhost:3400 DATABASE_URL=postgres://… SETUP_CODE=<installatiecode uit het log> \
 *     node tools/design-check/seed.js
 * Schrijft niets weg buiten de database; de inloggegevens staan in `credentials.js` (alleen voor lokaal testen).
 */
const { createDatabase } = require('../../src/database/db');
const { hashPassword } = require('../../src/crm/passwords');
const { accounts, ROLE_USERS, TRAVELLER_EMAIL } = require('./credentials');
const { assertLocalDatabase, assertLocalBaseUrl } = require('./guards');

const BASE_URL = process.env.DESIGN_BASE_URL || 'http://localhost:3400';

/** Fictieve reizigers voor de aanmeldingen (geen echte personen). */
const TRAVELLERS = [
  { gender: 'vrouw', first: 'Anna Maria', call: 'Anna', last: 'de Vries', email: TRAVELLER_EMAIL, city: 'Goes', payment: 'aanbetaling', church: 'PKN', particulars: 'Notenallergie, heeft altijd een EpiPen bij zich.' },
  { gender: 'man', first: 'Johannes Pieter', call: 'Hans', last: 'van den Berg-Achternaamlang', email: 'hans@example.nl', city: 'Middelburg', payment: 'totaal' },
  { gender: 'vrouw', first: 'Elisabeth', call: 'Lisa', last: 'Jansen', email: 'lisa@example.nl', city: 'Rotterdam', payment: 'aanbetaling' },
  { gender: 'man', first: 'Daniël', call: 'Daan', last: 'Bakker', email: 'daan@example.nl', city: 'Utrecht', payment: 'aanbetaling' },
  { gender: 'vrouw', first: 'Sophie', call: 'Sophie', last: 'Visser', email: 'sophie@example.nl', city: "'s-Hertogenbosch", payment: 'totaal' },
];

/**
 * Wacht kort; het aanmeldformulier weigert inzendingen die sneller dan drie seconden na het laden komen.
 * @param {number} milliseconds Wachttijd.
 * @returns {Promise<void>}
 */
const pause = (milliseconds) => new Promise((resolve) => { setTimeout(resolve, milliseconds); });

/**
 * Maakt de eerste beheerder aan via het installatiescherm.
 * @param {any} page Playwright-pagina.
 * @param {any} admin Eerste beheerder uit `accounts()`.
 * @returns {Promise<void>}
 */
async function installAdmin(page, admin) {
  await page.goto(`${BASE_URL}/app/installatie/`);
  await page.fill('[name=code]', process.env.SETUP_CODE || '');
  await page.fill('[name=name]', admin.name);
  await page.fill('[name=email]', admin.email);
  await page.fill('[name=password]', admin.password);
  await page.fill('[name=password2]', admin.password);
  await Promise.all([page.waitForLoadState('load'), page.click('button[type=submit]')]);
}

/**
 * Zoekt een aantal reizen met een toekomstige vertrekdatum die nog niet vol zijn.
 * @param {AvantaDb} db Database.
 * @returns {Promise<Array<{slug: string}>>} Reizen.
 */
async function openTrips(db) {
  return db.query(`SELECT slug FROM trips WHERE departure_date > now() AND NOT fully_booked AND price_cents > 0
    ORDER BY departure_date LIMIT 3`);
}

/**
 * Vult het openbare aanmeldformulier in en verstuurt het.
 * @param {any} page Playwright-pagina.
 * @param {string} slug Slug van de reis.
 * @param {any} traveller Reiziger uit `TRAVELLERS`.
 * @returns {Promise<number>} HTTP-status van het antwoord.
 */
async function submitBooking(page, slug, traveller) {
  await page.goto(`${BASE_URL}/aanmelden/?reis=${encodeURIComponent(slug)}`);
  const form = page.locator('form').filter({ has: page.locator('[name=first_names]') });
  await form.locator(`[name=gender][value=${traveller.gender}]`).check();
  await form.locator('[name=first_names]').fill(traveller.first);
  await form.locator('[name=call_name]').fill(traveller.call);
  await form.locator('[name=last_name]').fill(traveller.last);
  await form.locator('[name=birth_date]').fill('1990-05-17');
  await form.locator('[name=mobile]').fill('0612345678');
  await form.locator('[name=email]').fill(traveller.email);
  await form.locator('[name=email_confirm]').fill(traveller.email);
  await form.locator('[name=street]').fill('Voorbeeldstraat 12');
  await form.locator('[name=postal_code]').fill('4461 AB');
  await form.locator('[name=city]').fill(traveller.city);
  await form.locator('[name=occupation]').fill('Verpleegkundige');
  if (traveller.church) {
    await form.locator('[name=church]').fill(traveller.church);
    await form.locator('[name=consent_religion]').check();
  }
  await form.locator('[name=emergency_phone]').fill('0687654321');
  await form.locator('[name=nationality]').fill('Nederlandse');
  await form.locator('[name=document_type][value=paspoort]').check();
  await form.locator('[name=document_number]').fill('NW1234567');
  await form.locator('[name=document_valid_until]').fill('2031-01-01');
  if (traveller.particulars) {
    await form.locator('[name=particulars]').fill(traveller.particulars);
    await form.locator('[name=consent_health]').check();
  }
  for (const name of ['earlier_trip', 'credit_card', 'driver_interest', 'driver_before']) {
    await form.locator(`[name=${name}][value=nee]`).check();
  }
  await form.locator(`[name=payment_choice][value=${traveller.payment}]`).check();
  await form.locator('[name=consent]').check();
  await pause(3200);
  const [response] = await Promise.all([page.waitForNavigation(), form.locator('button[type=submit]').click()]);
  return response ? response.status() : 0;
}

/**
 * Logt in op het CRM (zonder tweede stap: die staat standaard uit tot de livegang).
 * @param {any} page Playwright-pagina.
 * @param {{email: string, password: string}} user Gebruiker.
 * @returns {Promise<void>}
 */
async function loginCrm(page, user) {
  await page.goto(`${BASE_URL}/app/inloggen/`);
  // Na de installatie is de beheerder al ingelogd; het CRM stuurt dan door naar het overzicht.
  if (!(await page.locator('[name=password]').count())) return;
  await page.fill('[name=email]', user.email);
  await page.fill('[name=password]', user.password);
  await Promise.all([page.waitForLoadState('load'), page.click('form button[type=submit]')]);
}

/**
 * Boekt een gedeeltelijke betaling op de eerste aanmelding, zodat de betaalschermen een saldo tonen.
 * @param {any} page Ingelogde pagina.
 * @param {AvantaDb} db Database.
 * @returns {Promise<void>}
 */
async function recordPayment(page, db) {
  const [booking] = await db.query('SELECT id FROM bookings ORDER BY id LIMIT 1');
  if (!booking) return;
  await page.goto(`${BASE_URL}/app/betalingen/${booking.id}/`);
  await page.fill('[name=bedrag]', '250,00');
  await Promise.all([page.waitForLoadState('load'), page.locator('form:has([name=bedrag][id=veld-bedrag]) button[type=submit]').first().click()]);
}

/**
 * Voert alle stappen uit.
 * @returns {Promise<void>}
 */
async function main() {
  assertLocalDatabase(process.env.DATABASE_URL || '');
  assertLocalBaseUrl(BASE_URL);
  // Alleen hier mag het wachtwoordbestand worden aangemaakt; check.js en overview.js lezen het.
  const { ADMIN, CUSTOMER } = accounts({ create: true });
  // Playwright is geen dependency van de app; het staat in de ontwikkelomgeving.
  // @ts-ignore -- zonder Playwright in node_modules zijn er geen typen; het pakket wordt alleen hier geladen.
  const { chromium } = require('playwright');
  const db = createDatabase(process.env.DATABASE_URL, { statementTimeoutMs: 0 });
  const browser = await chromium.launch();
  try {
    const page = await browser.newPage();
    const [{ count }] = await db.query('SELECT count(*)::int AS count FROM users');
    if (count === 0) await installAdmin(page, ADMIN);
    const hash = await hashPassword(ADMIN.password);
    // Staan er al gebruikers (bijv. na de testdata van `src/dev/seed/`, zoals in CI), dan maakt het installatiescherm
    // geen beheerder aan; de testbeheerder komt dan hier rechtstreeks in de database.
    for (const user of [{ ...ADMIN, role: 'beheerder' }, ...ROLE_USERS]) {
      await db.query(`INSERT INTO users (email, name, role, password_hash) VALUES ($1, $2, $3, $4) ON CONFLICT DO NOTHING`, [user.email, user.name, user.role, hash]);
    }
    // Bestaan de testaccounts al (eerdere run, wachtwoordbestand intussen opnieuw aangemaakt), dan krijgen ze het
    // huidige wachtwoord; anders faalt het inloggen in de controle.
    await db.query('UPDATE users SET password_hash = $1 WHERE lower(email) = ANY($2::text[])',
      [hash, [ADMIN.email, ...ROLE_USERS.map((user) => user.email)].map((email) => email.toLowerCase())]);
    const [{ bookings }] = await db.query('SELECT count(*)::int AS bookings FROM bookings');
    if (bookings === 0) {
      const trips = await openTrips(db);
      for (const [index, traveller] of TRAVELLERS.entries()) {
        const status = await submitBooking(page, trips[index % trips.length].slug, traveller);
        console.log(`aanmelding ${traveller.call}: ${status}`);
      }
    }
    await db.query(`INSERT INTO customer_accounts (email, password_hash, verified_at) VALUES ($1, $2, now())
      ON CONFLICT (email) DO UPDATE SET password_hash = EXCLUDED.password_hash`, [CUSTOMER.email, await hashPassword(CUSTOMER.password)]);
    await loginCrm(page, ADMIN);
    await recordPayment(page, db);
    await seedInfobrieven(db);
    console.log('testgegevens klaar');
  } finally {
    await browser.close();
    await db.close();
  }
}

/**
 * Zet een concept en een verstuurde infobrief klaar (rechtstreeks in de database: lokaal is geen mailserver), zodat de
 * schermen onder /app/infobrieven/ iets te tonen hebben. Doet niets als er al infobrieven zijn.
 * @param {AvantaDb} db Database.
 * @returns {Promise<void>}
 */
async function seedInfobrieven(db) {
  const [{ total }] = await db.query('SELECT count(*)::int AS total FROM infobrieven');
  const [trip] = await db.query("SELECT trip_id AS id FROM bookings WHERE status <> 'geannuleerd' AND trip_id IS NOT NULL ORDER BY id LIMIT 1");
  if (total > 0 || !trip) return;
  await db.query(`INSERT INTO infobrieven (trip_id, subject, body_html) VALUES ($1, 'Infobrief: paklijst en vertrektijden', '<h2>Paklijst</h2><ul><li>Slaapzak</li><li>Zaklamp</li></ul><p>We vertrekken om <strong>8.00 uur</strong> vanaf het kantoor.</p>')`, [trip.id]);
  const [sent] = await db.query(`INSERT INTO infobrieven (trip_id, subject, body_html, status, send_started_at, send_finished_at)
    VALUES ($1, 'Welkom bij de reis', '<p>Fijn dat je meegaat! Binnenkort volgt de paklijst.</p>', 'verzonden', now() - interval '1 day', now() - interval '1 day') RETURNING id`, [trip.id]);
  await db.query(`INSERT INTO infobrief_recipients (infobrief_id, booking_id, role, status, sent_at)
    SELECT $1, b.id, 'deelnemer', 'verzonden', now() - interval '1 day' FROM bookings b WHERE b.trip_id = $2 AND b.status <> 'geannuleerd'`, [sent.id, trip.id]);
}

if (require.main === module) main().catch((error) => { console.error(error); process.exitCode = 1; });

// Doorgegeven voor bestaande aanroepers; de controles zelf staan in guards.js.
module.exports = { assertLocalDatabase, assertLocalBaseUrl };
