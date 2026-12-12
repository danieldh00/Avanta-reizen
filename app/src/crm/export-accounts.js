// @ts-check
/**
 * Exporteert de gebruikers en instellingen van dit (oude) CRM voor de overstap naar het nieuwe CRM, in de
 * app-container (zelfde omgeving als de app):
 *   node src/crm/export-accounts.js | <het commando avanta:import-node-accounts van het nieuwe CRM>
 *
 * Het document gaat naar de standaarduitvoer en bevat geheimen: scrypt-hashes van wachtwoorden, het geheim van
 * tweestapsverificatie en de geheimen onder de instellingen, ontsleuteld met de kluis. Het is bedoeld voor een pipe
 * rechtstreeks naar het nieuwe CRM (servertaak `004-testomgeving-overstappen`) en komt nooit in een bestand, log of
 * terminal. Foutmeldingen en aantallen gaan naar de standaardfout, zonder waarden. Alleen lezen: dit CRM verandert niet.
 *
 * Wat niet meegaat: herstelcodes (hier staat alleen een SHA-256 van elke code, die zijn niet terug te halen) en sessies.
 * Uitgangscode 0 = gelukt, 1 = fout, 2 = geen hoofdsleutel.
 */
const { createDatabase } = require('../database/db');
const { createVault } = require('../security/vault');
const { connectionString, masterKeyAvailable, existingMasterKey } = require('../shared/cli-env');

/** Versie van het document; het nieuwe CRM weigert een andere versie. */
const VERSION = 1;

/**
 * Zet een tijdstip om naar tekst voor het document.
 * @param {Date|string|null|undefined} value Tijdstip uit de database.
 * @returns {string|null} ISO-tekst, of null.
 */
function isoOrNull(value) {
  return value ? new Date(value).toISOString() : null;
}

/**
 * Leest de gebruikers met hun wachtwoordhash, reisleiderprofiel (op slug) en tweestapsverificatie.
 * @param {AvantaDb} db Database.
 * @param {{open: Function}} vault Kluis.
 * @returns {Promise<any[]>} Gebruikers voor het document.
 */
async function exportUsers(db, vault) {
  const rows = await db.query(
    `SELECT u.id, u.email, u.name, u.role, u.password_hash, u.active, u.last_login_at, u.created_at,
            u.totp_secret, u.totp_enabled_at, g.slug AS guide_slug
       FROM users u LEFT JOIN guides g ON g.id = u.guide_id
      ORDER BY u.id`,
  );
  return rows.map((/** @type {any} */ row) => ({
    email: String(row.email).trim().toLowerCase(),
    name: row.name,
    role: row.role,
    active: row.active,
    passwordHash: row.password_hash,
    guideSlug: row.guide_slug || null,
    lastLoginAt: isoOrNull(row.last_login_at),
    createdAt: isoOrNull(row.created_at),
    // Alleen een bevestigde tweestapsverificatie gaat mee; het geheim staat hier met de kluis versleuteld.
    twoFactor: row.totp_secret && row.totp_enabled_at
      ? { secret: vault.open(row.totp_secret, `users:totp:${row.id}`), confirmedAt: isoOrNull(row.totp_enabled_at) }
      : null,
  }));
}

/**
 * Leest de opgeslagen instellingen (alleen wat is aangepast; de rest is de standaardwaarde). Een geheim staat in de
 * database als `{"enc": …}` en wordt hier ontsleuteld.
 * @param {AvantaDb} db Database.
 * @param {{open: Function}} vault Kluis.
 * @returns {Promise<{settings: {key: string, value: any}[], unreadable: string[]}>} Instellingen, en de sleutels die niet te lezen waren.
 */
async function exportSettings(db, vault) {
  const rows = await db.query('SELECT key, value FROM settings ORDER BY key');
  /** @type {{key: string, value: any}[]} */
  const settings = [];
  /** @type {string[]} */
  const unreadable = [];
  for (const row of rows) {
    try {
      const parsed = JSON.parse(row.value);
      if (parsed && typeof parsed === 'object' && typeof parsed.enc === 'string') {
        const opened = vault.open(parsed.enc);
        if (!opened || opened.key !== row.key || typeof opened.value !== 'string') throw new Error('geheim hoort niet bij deze instelling');
        settings.push({ key: row.key, value: opened.value });
      } else {
        settings.push({ key: row.key, value: parsed });
      }
    } catch {
      unreadable.push(row.key);
    }
  }
  return { settings, unreadable };
}

/**
 * Bouwt het document voor het nieuwe CRM.
 * @param {AvantaDb} db Database.
 * @param {{open: Function}} vault Kluis.
 * @returns {Promise<{document: {version: number, users: any[], settings: any[]}, unreadable: string[]}>} Document en de onleesbare instellingen.
 */
async function buildExport(db, vault) {
  const users = await exportUsers(db, vault);
  const { settings, unreadable } = await exportSettings(db, vault);
  return { document: { version: VERSION, users, settings }, unreadable };
}

/**
 * Schrijft het document naar de standaarduitvoer en de aantallen naar de standaardfout.
 * @returns {Promise<number>} Uitgangscode.
 */
async function main() {
  if (!masterKeyAvailable()) {
    console.error('Er is geen hoofdsleutel (AVANTA_MASTER_KEY of DATA_DIR/master-key); start de app eerst één keer.');
    return 2;
  }
  const db = createDatabase(connectionString(), { statementTimeoutMs: 0 });
  try {
    const { document, unreadable } = await buildExport(db, createVault(existingMasterKey()));
    process.stdout.write(`${JSON.stringify(document)}\n`);
    console.error(`Oude CRM: ${document.users.length} gebruiker(s) en ${document.settings.length} instelling(en) geëxporteerd.`);
    if (unreadable.length) console.error(`Niet te lezen (niet meegenomen): ${unreadable.join(', ')}.`);
    return 0;
  } finally {
    await db.close();
  }
}

if (require.main === module) {
  main().then((code) => { process.exitCode = code; }, (error) => {
    console.error(`Fout: ${error.message}`);
    process.exitCode = 1;
  });
}

module.exports = { buildExport, exportUsers, exportSettings, main, VERSION };
