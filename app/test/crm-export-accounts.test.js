/**
 * Tests voor `src/crm/export-accounts.js`: het document voor de overstap naar het nieuwe CRM bevat de gebruikers met
 * hun scrypt-hash, het ontsleutelde 2FA-geheim en de ontsleutelde instellingen, en geeft geen herstelcodes mee.
 * De databasetest draait in een eigen schema en wordt overgeslagen zonder TEST_DATABASE_URL.
 */
const test = require('node:test');
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const { createDatabase } = require('../src/database/db');
const { createVault } = require('../src/security/vault');
const { hashPassword } = require('../src/crm/passwords');
const { buildExport, VERSION } = require('../src/crm/export-accounts');

const DATABASE_URL = process.env.TEST_DATABASE_URL;
const SCHEMA = 'crm_export_accounts_test';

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

test('export: gebruikers, 2FA-geheim en instellingen voor het nieuwe CRM', { skip: !DATABASE_URL && 'TEST_DATABASE_URL ontbreekt' }, async (testContext) => {
  const admin = createDatabase(DATABASE_URL);
  await admin.query(`DROP SCHEMA IF EXISTS ${SCHEMA} CASCADE`);
  await admin.query(`CREATE SCHEMA ${SCHEMA}`);
  await admin.close();
  const db = createDatabase(withSchema(DATABASE_URL));
  testContext.after(() => db.close());
  await db.migrate();
  const vault = createVault(crypto.randomBytes(32));
  const hash = await hashPassword('een lang wachtwoord 123');

  const [guide] = await db.query("INSERT INTO guides (slug, name) VALUES ('anna-de-vries', 'Anna de Vries') RETURNING id");
  const [owner] = await db.query(
    "INSERT INTO users (email, name, role, password_hash, totp_enabled_at, last_login_at) VALUES ('Daniel@Example.nl ', 'Daniël', 'beheerder', $1, now(), now()) RETURNING id",
    [hash],
  );
  await db.query('UPDATE users SET totp_secret = $1 WHERE id = $2', [vault.seal('JBSWY3DPEHPK3PXP', `users:totp:${owner.id}`), owner.id]);
  await db.query("INSERT INTO users (email, name, role, password_hash, guide_id, active, totp_secret) VALUES ('leider@example.nl', 'Anna', 'reisleider', $1, $2, false, 'half-afgemaakt')", [hash, guide.id]);
  await db.query('INSERT INTO settings (key, value) VALUES ($1, $2), ($3, $4), ($5, $6), ($7, $8)', [
    'seoIndexing', 'true',
    'siteName', JSON.stringify('Avanta Reizen'),
    'mailPassword', JSON.stringify({ enc: vault.seal({ key: 'mailPassword', value: 'geheim-wachtwoord' }) }),
    'kapotGeheim', JSON.stringify({ enc: vault.seal({ key: 'andereSleutel', value: 'x' }) }),
  ]);

  const { document, unreadable } = await buildExport(db, vault);
  assert.equal(document.version, VERSION);
  assert.equal(document.users.length, 2);
  const [first, second] = document.users;
  assert.equal(first.email, 'daniel@example.nl');
  assert.equal(first.passwordHash, hash);
  assert.deepEqual(first.twoFactor && first.twoFactor.secret, 'JBSWY3DPEHPK3PXP');
  assert.equal(first.guideSlug, null);
  assert.equal(second.guideSlug, 'anna-de-vries');
  assert.equal(second.active, false);
  assert.equal(second.twoFactor, null, 'een niet bevestigde 2FA gaat niet mee');
  assert.ok(!JSON.stringify(document).includes('totp_recovery'), 'geen herstelcodes in het document');

  const byKey = Object.fromEntries(document.settings.map((setting) => [setting.key, setting.value]));
  assert.deepEqual(byKey, { seoIndexing: true, siteName: 'Avanta Reizen', mailPassword: 'geheim-wachtwoord' });
  assert.deepEqual(unreadable, ['kapotGeheim'], 'een geheim dat niet bij zijn sleutel hoort, wordt gemeld en niet meegenomen');
});
