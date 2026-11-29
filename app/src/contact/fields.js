// @ts-check
/**
 * Velden en validatie van het contactformulier op `/contact/`. Gelijk aan het formulier van de huidige site (naam,
 * telefoonnummer, e-mailadres, bericht en akkoord met de privacyverklaring), aangevuld met een optioneel onderwerp.
 * De controle is één Zod-schema, gemaakt uit dezelfde velden (`shared/form-schema.js`).
 */

const { schemaFromFields, parseForm } = require('../shared/form-schema');

/** De velden in de volgorde van het formulier. */
const CONTACT_FIELDS = /** @type {const} */ ([
  { name: 'name', label: 'Naam', required: true, max: 120, autocomplete: 'name', full: true },
  { name: 'phone', label: 'Telefoonnummer', type: 'tel', max: 30, autocomplete: 'tel' },
  { name: 'email', label: 'E-mailadres', type: 'email', required: true, max: 200, autocomplete: 'email' },
  { name: 'subject', label: 'Onderwerp', max: 150, full: true },
  { name: 'message', label: 'Bericht', type: 'textarea', required: true, max: 5000 },
  { name: 'consent', label: 'Ik ga akkoord met de opslag en verwerking van mijn gegevens door deze website, zoals vermeld in onze', type: 'checkbox', required: true },
]);

/** Het schema van het contactformulier: een tekst per veld, met de regels uit `CONTACT_FIELDS`. */
const CONTACT_SCHEMA = schemaFromFields(CONTACT_FIELDS, { consentMessage: 'Ga akkoord met de privacyverklaring om je bericht te versturen.' });

/**
 * De gecontroleerde waarden van het contactformulier.
 * @typedef {import('zod').infer<typeof CONTACT_SCHEMA>} ContactValues
 */

/**
 * Controleert en normaliseert de invoer van het contactformulier.
 * @param {Record<string, unknown>} body Ingezonden velden.
 * @returns {{values: ContactValues, errors: Record<string, string>}} Opgeschoonde waarden en fouten per veld.
 */
function validateContact(body) {
  return parseForm(CONTACT_SCHEMA, CONTACT_FIELDS, body);
}

module.exports = { CONTACT_FIELDS, CONTACT_SCHEMA, validateContact };
