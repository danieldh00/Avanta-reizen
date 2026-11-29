/**
 * Tests voor de regels die de database zelf afdwingt (migratie 35) en voor de databaselaag (`database/db.js`): één
 * reisleider per reis, vaste keuzes en bedragen, de index voor recente statuswijzigingen, de tijdslimiet per query, de
 * naam van de verbinding en een transactie waarvan de verbinding wegvalt. Draait in een eigen schema.
 */
const test = require('node:test');
const assert = require('node:assert/strict');
const { createDatabase, poolOptions, DEFAULT_STATEMENT_TIMEOUT_MS, APPLICATION_NAME } = require('../src/database/db');
const migration = require('../src/database/migrations/035-database-regels-afdwingen');

const DATABASE_URL = process.env.TEST_DATABASE_URL;
const SCHEMA = 'database_rules_test';
const SKIP = !DATABASE_URL && 'TEST_DATABASE_URL ontbreekt';

/** De constraints van migratie 35, per tabel. */
const CONSTRAINTS = {
  bookings: ['bookings_gender_check', 'bookings_payment_choice_check', 'bookings_price_cents_check'],
  persons: ['persons_gender_check'],
  booking_events: ['booking_events_from_status_check', 'booking_events_to_status_check'],
  trip_categories: ['trip_categories_kind_check'],
  trips: ['trips_price_cents_check', 'trips_old_price_cents_check', 'trips_extra_costs_cents_check', 'trips_deposit_cents_check'],
};

/**
 * Voegt een verbindingsoptie toe die het zoekpad op het testschema zet.
 * @param {string} url Verbindings-URL.
 * @returns {string} URL met `options=-c search_path=…`.
 */
function withSchema(url) {
  const parsed = new URL(url);
  parsed.searchParams.set('options', `-c search_path=${SCHEMA}`);
  return parsed.toString();
}

/**
 * Maakt een leeg testschema met alle migraties.
 * @param {any} testContext Context van de test (sluit de verbinding na afloop).
 * @returns {Promise<any>} De database.
 */
async function freshDatabase(testContext) {
  const admin = createDatabase(DATABASE_URL);
  await admin.query(`DROP SCHEMA IF EXISTS ${SCHEMA} CASCADE`);
  await admin.query(`CREATE SCHEMA ${SCHEMA}`);
  await admin.close();
  const db = createDatabase(withSchema(DATABASE_URL));
  testContext.after(() => db.close());
  await db.migrate();
  return db;
}

test('migratie 35 op een database met oude gegevens', { skip: SKIP }, async (testContext) => {
  const db = await freshDatabase(testContext);

  // Terug naar de stand van vóór migratie 35.
  await db.query('DROP INDEX trip_guides_trip_key');
  await db.query('DROP INDEX booking_events_recent_idx');
  for (const [table, names] of Object.entries(CONSTRAINTS)) {
    for (const name of names) await db.query(`ALTER TABLE ${table} DROP CONSTRAINT ${name}`);
  }
  // Een reis met twee reisleiders, een reis met één, en een categorie met een soort die niet (meer) bestaat.
  const guide = async (slug) => (await db.query('INSERT INTO guides (slug, name) VALUES ($1, $1) RETURNING id', [slug]))[0].id;
  const trip = async (slug) => (await db.query('INSERT INTO trips (slug, title) VALUES ($1, $1) RETURNING id', [slug]))[0].id;
  const [anna, bram, carla] = [await guide('anna'), await guide('bram'), await guide('carla')];
  const [double, single] = [await trip('dubbel'), await trip('enkel')];
  await db.query('INSERT INTO trip_guides (trip_id, guide_id, sort_order) VALUES ($1, $2, 2), ($1, $3, 1), ($4, $5, 0)', [double, anna, bram, single, carla]);
  await db.query("INSERT INTO trip_categories (slug, name, kind) VALUES ('oud', 'Oud', 'vervallen-soort')");

  await db.query(migration.sql);

  // T01: de eerste reisleider (laagste volgorde) blijft, een tweede kan er niet meer bij.
  const links = await db.query('SELECT trip_id, guide_id FROM trip_guides ORDER BY trip_id');
  assert.deepEqual(links, [{ trip_id: double, guide_id: bram }, { trip_id: single, guide_id: carla }]);
  await assert.rejects(db.query('INSERT INTO trip_guides (trip_id, guide_id) VALUES ($1, $2)', [single, anna]), { code: '23505' });

  // T04: de index voor recente statuswijzigingen bestaat.
  const [index] = await db.query("SELECT indexdef FROM pg_indexes WHERE schemaname = $1 AND indexname = 'booking_events_recent_idx'", [SCHEMA]);
  assert.match(index.indexdef, /created_at DESC, id DESC/);

  // T06: alle constraints staan er; alleen die met een oude afwijkende rij is niet gevalideerd, en de app start toch.
  const rows = await db.query(
    `SELECT c.conname, c.convalidated FROM pg_constraint c JOIN pg_namespace n ON n.oid = c.connamespace
      WHERE n.nspname = $1 AND c.conname = ANY($2::text[])`,
    [SCHEMA, Object.values(CONSTRAINTS).flat()],
  );
  assert.equal(rows.length, Object.values(CONSTRAINTS).flat().length);
  assert.deepEqual(rows.filter((row) => !row.convalidated).map((row) => row.conname), ['trip_categories_kind_check']);
  // Ook de niet-gevalideerde regel geldt voor nieuwe rijen.
  await assert.rejects(db.query("INSERT INTO trip_categories (slug, name, kind) VALUES ('nieuw', 'Nieuw', 'vervallen-soort')"), { code: '23514' });
  await db.query("INSERT INTO trip_categories (slug, name, kind) VALUES ('goed', 'Goed', 'bestemming')");
});

test('migratie 35: vaste keuzes en bedragen op een nieuwe database', { skip: SKIP }, async (testContext) => {
  const db = await freshDatabase(testContext);
  const rows = await db.query(
    `SELECT c.conname FROM pg_constraint c JOIN pg_namespace n ON n.oid = c.connamespace
      WHERE n.nspname = $1 AND c.conname = ANY($2::text[]) AND c.convalidated`,
    [SCHEMA, Object.values(CONSTRAINTS).flat()],
  );
  assert.equal(rows.length, Object.values(CONSTRAINTS).flat().length, 'op een schone database is alles gevalideerd');

  const violation = { code: '23514' };
  await assert.rejects(db.query("INSERT INTO trips (slug, title, price_cents) VALUES ('min', 'Min', -1)"), violation);
  await assert.rejects(db.query("INSERT INTO trips (slug, title, deposit_cents) VALUES ('min', 'Min', -1)"), violation);
  const [trip] = await db.query("INSERT INTO trips (slug, title, price_cents, old_price_cents, extra_costs_cents, deposit_cents) VALUES ('ok', 'Ok', 0, NULL, 2500, 15000) RETURNING id");
  assert.ok(trip.id);

  await assert.rejects(db.query("INSERT INTO persons (first_names, last_name, email, match_key, gender) VALUES ('A', 'B', 'a@example.com', 'k', 'anders')"), violation);
  await db.query("INSERT INTO persons (first_names, last_name, email, match_key, gender) VALUES ('A', 'B', 'a@example.com', 'k', 'vrouw'), ('', 'Verwijderd', '', 'k2', '')");

  /**
   * Voegt een aanmelding toe met de gegeven afwijkende velden.
   * @param {Record<string, any>} fields Velden die van de standaard afwijken.
   * @returns {Promise<any[]>} De rij met het id.
   */
  const insertBooking = (fields) => {
    const values = {
      reference: `AV-${Math.random().toString(16).slice(2, 10)}`, trip_title: 'Reis', gender: 'man', first_names: 'A', call_name: 'A', last_name: 'B',
      email: 'a@example.com', mobile: '0612345678', street: 'Straat 1', postal_code: '1234 AB', city: 'Goes', earlier_trip: false, credit_card: false,
      driver_interest: false, driver_before: false, payment_method: 'handmatig', payment_choice: 'aanbetaling', consent_at: new Date(), ...fields,
    };
    const columns = Object.keys(values);
    return db.query(`INSERT INTO bookings (${columns.join(', ')}) VALUES (${columns.map((unused, index) => `$${index + 1}`).join(', ')}) RETURNING id`, Object.values(values));
  };
  await assert.rejects(insertBooking({ gender: 'anders' }), violation);
  await assert.rejects(insertBooking({ payment_choice: 'later' }), violation);
  await assert.rejects(insertBooking({ price_cents: -5 }), violation);
  const [booking] = await insertBooking({ gender: '', payment_choice: 'totaal', price_cents: 184900 });

  await assert.rejects(db.query("INSERT INTO booking_events (booking_id, from_status, to_status) VALUES ($1, 'nieuw', 'onbekend')", [booking.id]), violation);
  await assert.rejects(db.query("INSERT INTO booking_events (booking_id, from_status, to_status) VALUES ($1, 'onbekend', 'nieuw')", [booking.id]), violation);
  await db.query("INSERT INTO booking_events (booking_id, from_status, to_status) VALUES ($1, NULL, 'nieuw'), ($1, 'nieuw', 'bevestigd')", [booking.id]);
});

test('databasepool: tijdslimiet per query en naam van de verbinding', { skip: SKIP }, async (testContext) => {
  assert.equal(poolOptions('postgres://x', {}).statement_timeout, DEFAULT_STATEMENT_TIMEOUT_MS);
  assert.equal(poolOptions('postgres://x', { DATABASE_STATEMENT_TIMEOUT_MS: '250' }).statement_timeout, 250);
  assert.equal(poolOptions('postgres://x', { DATABASE_STATEMENT_TIMEOUT_MS: 'abc' }).statement_timeout, DEFAULT_STATEMENT_TIMEOUT_MS);
  assert.equal(poolOptions('postgres://x', {}).application_name, APPLICATION_NAME);

  const previous = process.env.DATABASE_STATEMENT_TIMEOUT_MS;
  process.env.DATABASE_STATEMENT_TIMEOUT_MS = '200';
  const db = createDatabase(DATABASE_URL);
  if (previous === undefined) delete process.env.DATABASE_STATEMENT_TIMEOUT_MS; else process.env.DATABASE_STATEMENT_TIMEOUT_MS = previous;
  testContext.after(() => db.close());

  const [row] = await db.query("SELECT current_setting('application_name') AS name, current_setting('statement_timeout') AS timeout");
  assert.deepEqual(row, { name: APPLICATION_NAME, timeout: '200ms' });
  // Een query die te lang duurt wordt afgebroken (57014 = query_canceled); de pool blijft daarna bruikbaar.
  await assert.rejects(db.query('SELECT pg_sleep(2)'), { code: '57014' });
  assert.deepEqual(await db.query('SELECT 1 AS ok'), [{ ok: 1 }]);

  // De opdrachtregel (back-up, sleutelrotatie, import) vraagt om geen limiet: lang werk wordt daar niet afgebroken.
  // Ook als de rol zelf een limiet heeft: de 0 moet echt meegestuurd worden (een ruime waarde, andere tests merken er niets van).
  await db.query("ALTER ROLE CURRENT_USER SET statement_timeout = '7min'");
  testContext.after(async () => {
    const cleanup = createDatabase(DATABASE_URL);
    await cleanup.query('ALTER ROLE CURRENT_USER RESET statement_timeout');
    await cleanup.close();
  });
  const unlimited = createDatabase(DATABASE_URL, { statementTimeoutMs: 0 });
  testContext.after(() => unlimited.close());
  assert.deepEqual(await unlimited.query("SELECT current_setting('statement_timeout') AS timeout"), [{ timeout: '0' }]);
});

test('transactie: valt de verbinding weg, dan komt de oorspronkelijke fout terug en blijft de pool bruikbaar', { skip: SKIP }, async (testContext) => {
  const db = createDatabase(DATABASE_URL);
  testContext.after(() => db.close());
  const own = new Error('eigen fout van het werk');
  let brokenPid = 0;
  await assert.rejects(db.transaction(async (client) => {
    [{ pid: brokenPid }] = await client.query('SELECT pg_backend_pid() AS pid');
    // De database beëindigt deze verbinding; de ROLLBACK daarna kan dus niet meer lukken.
    await client.query('SELECT pg_terminate_backend(pg_backend_pid())').catch(() => {});
    throw own;
  }), (error) => error === own);
  // De kapotte verbinding komt niet terug in de pool: de volgende query loopt over een andere.
  const [{ pid: nextPid }] = await db.query('SELECT pg_backend_pid() AS pid');
  assert.ok(brokenPid && nextPid !== brokenPid);
  // Een gewone fout draait de transactie terug en geeft de verbinding heel terug.
  await assert.rejects(db.transaction(async (client) => {
    await client.query('CREATE TEMP TABLE transactie_test (id int) ON COMMIT DROP');
    throw own;
  }), (error) => error === own);
  // Na een gewone fout is de verbinding heel teruggegeven en opnieuw te gebruiken.
  assert.deepEqual(await db.query('SELECT pg_backend_pid() AS pid'), [{ pid: nextPid }]);
});
