// @ts-check
/**
 * Wat de opdrachtregelhulpmiddelen (back-up, CRM, sleutelrotatie, testdata) uit de omgeving lezen: de verbinding met de
 * database en de bestaande hoofdsleutel. Een hulpmiddel maakt nooit zelf een nieuwe hoofdsleutel aan: met een andere
 * sleutel dan de app zijn versleutelde gegevens en back-ups onleesbaar.
 */
const fs = require('node:fs');
const path = require('node:path');
const { DATA_DIR } = require('../paths');
const { loadMasterKey } = require('../security/vault');

/**
 * De verbindings-URL van de database.
 * @returns {string} DATABASE_URL (of de inhoud van DATABASE_URL_FILE).
 * @throws {Error} Als er geen verbinding is ingesteld.
 */
function connectionString() {
  const url = process.env.DATABASE_URL || (process.env.DATABASE_URL_FILE ? fs.readFileSync(process.env.DATABASE_URL_FILE, 'utf8').trim() : '');
  if (!url) throw new Error('DATABASE_URL ontbreekt.');
  return url;
}

/**
 * Of er al een hoofdsleutel is.
 * @returns {boolean} Waar als AVANTA_MASTER_KEY(_FILE) is gezet of `DATA_DIR/master-key` bestaat.
 */
function masterKeyAvailable() {
  return Boolean(process.env.AVANTA_MASTER_KEY || process.env.AVANTA_MASTER_KEY_FILE || fs.existsSync(path.join(DATA_DIR, 'master-key')));
}

/**
 * Leest de hoofdsleutel, zonder er een aan te maken.
 * @returns {Buffer} De sleutel.
 * @throws {Error} Als er geen sleutel is ingesteld.
 */
function existingMasterKey() {
  if (!masterKeyAvailable()) throw new Error('Geen hoofdsleutel gevonden (AVANTA_MASTER_KEY, AVANTA_MASTER_KEY_FILE of DATA_DIR/master-key).');
  return loadMasterKey();
}

module.exports = { connectionString, masterKeyAvailable, existingMasterKey };
