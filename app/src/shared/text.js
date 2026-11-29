// @ts-check
/**
 * Gedeelde hulpfuncties voor tekst uit formulieren, bestanden en koppelingen: stuurtekens verwijderen, inkorten, een
 * e-mailadres of id controleren. Eén plek, zodat elke module dezelfde regels gebruikt.
 */

/** Stuurtekens (ASCII 0–31 en 127), één of meer achter elkaar. */
// eslint-disable-next-line no-control-regex
const CONTROL_CHARACTERS = /[\u0000-\u001f\u007f]+/g;

/**
 * Leest een tekstveld uit een formulier: ingekort en zonder witruimte aan de randen.
 * @param {*} value Invoer.
 * @param {number} max Hoogste lengte.
 * @returns {string} Tekst, of leeg als de invoer geen tekst is.
 */
function textField(value, max) {
  return typeof value === 'string' ? value.trim().slice(0, max) : '';
}

/**
 * Tekst op één regel: stuurtekens worden een spatie, witruimte aan de randen weg, ingekort.
 * @param {*} value Invoer.
 * @param {number} max Hoogste lengte.
 * @param {{collapse?: boolean}} [options] `collapse`: ook elke reeks witruimte terugbrengen tot één spatie.
 * @returns {string} Tekst, of leeg als de invoer geen tekst is.
 */
function cleanLine(value, max, options = {}) {
  if (typeof value !== 'string') return '';
  const text = value.replace(CONTROL_CHARACTERS, ' ');
  return (options.collapse ? text.replace(/\s+/g, ' ') : text).trim().slice(0, max);
}

/**
 * Als `cleanLine`, maar voor een waarde uit een bestand of koppeling die ook een getal kan zijn: die wordt eerst tekst.
 * @param {*} value Invoer.
 * @param {number} max Hoogste lengte.
 * @returns {string} Tekst, leeg bij `null` of `undefined`.
 */
function cleanValue(value, max) {
  return cleanLine(value == null ? '' : String(value), max);
}

/**
 * Normaliseert een e-mailadres (spaties weg, kleine letters) en controleert het.
 * @param {*} value Invoer.
 * @returns {string} E-mailadres, of leeg als het ongeldig is.
 */
function normalizeEmail(value) {
  const email = typeof value === 'string' ? value.trim().toLowerCase() : '';
  return email.length <= 200 && /^[^\s@<>]+@[^\s@<>]+\.[a-z]{2,}$/i.test(email) ? email : '';
}

/**
 * Of een waarde een id uit de database kan zijn (alleen cijfers, hoogstens negen).
 * @param {*} id Waarde uit de URL of een formulier.
 * @returns {boolean} Waar bij een geldig id.
 */
const validId = (id) => /^\d{1,9}$/.test(String(id));

/**
 * Een tijdstip als ISO-tekst, of leeg.
 * @param {*} value Invoer.
 * @returns {string} ISO-tijdstip, of leeg als de invoer geen geldig tijdstip is.
 */
function isoOrEmpty(value) {
  return typeof value === 'string' && !Number.isNaN(Date.parse(value)) ? new Date(value).toISOString() : '';
}

/**
 * Een waarde uit de querystring als tekst. Express geeft bij `?a=1&a=2` een lijst en bij `?a[b]=1` een object; die
 * tellen hier als leeg, zodat een route alleen met één gewone tekst verder werkt.
 * @param {unknown} value Waarde uit `req.query` (of `req.params`).
 * @returns {string} De tekst, of leeg als het geen tekst is.
 */
function queryText(value) {
  return typeof value === 'string' ? value : '';
}

/**
 * Kiest een sleutel uit een vaste lijst: de waarde als die een eigen sleutel van `allowed` is, anders de standaard.
 * Voor filters in de querystring (`?status=nieuw`).
 * @param {Record<string, unknown>} allowed Toegestane sleutels.
 * @param {unknown} value Waarde uit de querystring.
 * @param {string} fallback Standaard (ook bij een lijst of object).
 * @returns {string} Een sleutel van `allowed`, of de standaard.
 */
function allowedKey(allowed, value, fallback) {
  return typeof value === 'string' && Object.hasOwn(allowed, value) ? value : fallback;
}

module.exports = { CONTROL_CHARACTERS, textField, cleanLine, cleanValue, normalizeEmail, validId, isoOrEmpty, queryText, allowedKey };
