// @ts-check
/**
 * Hash van een geheim token (sessie, bevestigingslink, code), zoals het in de database staat. Het CRM en het
 * reizigersaccount bewaren nooit het token zelf, alleen deze hash.
 */
const crypto = require('node:crypto');

/**
 * SHA-256 van een token (hex).
 * @param {string} token Token uit de cookie of de link.
 * @returns {string} Hash.
 */
function hashToken(token) {
  return crypto.createHash('sha256').update(String(token)).digest('hex');
}

module.exports = { hashToken };
