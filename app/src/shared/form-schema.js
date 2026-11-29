// @ts-check
/**
 * Invoercontrole met Zod voor elk formulier dat uit een lijst velden bestaat (openbare formulieren, reizigersaccount,
 * CRM en Beheer). Eén bron: de velddefinitie (`name`, `type`, `required`, `max`, `options`, `check`, `messages`)
 * bepaalt het schema, en het type van de waarden volgt met `z.infer` uit het schema.
 *
 * Werkwijze van `parseForm`: eerst elke waarde schoonmaken (stuurtekens weg, witruimte samenvoegen, een vinkje alleen
 * als `ja`), dan het schema op die schone teksten. Zo zijn de schone waarden er ook bij een fout, om het formulier
 * opnieuw te tonen. Per veld telt de eerste melding.
 */

const { z } = require('zod');

/** Stuurtekens behalve tab en regeleinden; PostgreSQL weigert NUL in tekstkolommen (anders een 500). */
// eslint-disable-next-line no-control-regex
const FORM_CONTROL_CHARACTERS = /[\u0000-\u0008\u000B\u000C\u000E-\u001F\u007F]/g;

/** Vorm van een e-mailadres en een telefoonnummer zoals de formulieren ze altijd accepteerden. */
const EMAIL_PATTERN = /^[^\s@<>]+@[^\s@<>]+\.[a-z]{2,}$/i;
const PHONE_PATTERN = /^[+()\d\s-]{6,30}$/;

/** Vaste meldingen. */
const MESSAGES = {
  required: 'Dit veld is verplicht.',
  consent: 'Ga akkoord om verder te gaan.',
  option: 'Kies een van de opties.',
  email: 'Vul een geldig e-mailadres in.',
  phone: 'Vul een geldig telefoonnummer in.',
  date: 'Vul een geldige datum in.',
  invalid: 'Deze waarde klopt niet.',
};

/**
 * Eigen meldingen van één veld, in plaats van de vaste meldingen: `required` (leeg), `max` (te lang) en `invalid`
 * (elke vormcontrole: keuze, e-mailadres, telefoonnummer, datum, heel getal of de eigen `check`).
 * @typedef {{required?: string, max?: string, invalid?: string}} FieldMessages
 */

/**
 * Eén veld van een formulier, zoals de modules het beschrijven.
 * - `type`: soort invoer. Gewone tekst (standaard) op één regel; `textarea` houdt regeleinden; `richtext` en
 *   `password` blijven ongewijzigd (opgemaakte tekst gaat daarna door `sanitizeHtml`, een wachtwoord nooit veranderen);
 *   `checkbox` is aangevinkt met precies `checkedValue` (standaard `ja`); `email`, `tel`, `date` en `integer` krijgen
 *   een vormcontrole.
 * - `max`: hoogste lengte van een tekst, of de hoogste waarde van een `integer`; `min`: laagste waarde van een `integer`.
 * - `options`: de toegestane waarden; `check`: een eigen vormcontrole voor een ingevulde waarde (slug, bedrag, adres).
 * @typedef {{name: string, type?: string, required?: boolean, max?: number, min?: number,
 *   options?: ReadonlyArray<{value: string}>, check?: (value: string) => boolean, checkedValue?: string,
 *   messages?: FieldMessages}} FormField
 */

/** Soorten velden waarvan de invoer ongewijzigd blijft (geen witruimte of stuurtekens weghalen). */
const RAW_TYPES = new Set(['richtext', 'password']);

/**
 * Controleert of een datum (jjjj-mm-dd) bestaat.
 * @param {string} value De datum.
 * @returns {boolean} Waar als het een geldige datum is.
 */
function isValidDate(value) {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
  const date = new Date(`${value}T12:00:00Z`);
  return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value;
}

/**
 * Maakt de invoer van één veld schoon: zonder stuurtekens, regeleinden als `\n`, witruimte samengevoegd (behalve in
 * een tekstvak). Opgemaakte tekst en wachtwoorden blijven ongewijzigd. Een selectievakje telt alleen als akkoord met
 * precies de waarde die het formulier verstuurt (bewijs voor het tijdstip van de toestemming).
 * @param {{type?: string, checkedValue?: string}} field Veld.
 * @param {unknown} raw Ingezonden waarde.
 * @returns {string} Schone waarde, of een lege tekst.
 */
function cleanFieldInput(field, raw) {
  if (typeof raw !== 'string') return '';
  if (field.type && RAW_TYPES.has(field.type)) return raw;
  let value = raw.replace(FORM_CONTROL_CHARACTERS, '').replace(/\r\n/g, '\n').trim();
  if (field.type !== 'textarea') value = value.replace(/\s+/g, ' ');
  if (field.type === 'checkbox' && value !== (field.checkedValue || 'ja')) value = '';
  return value;
}

/**
 * Of een tekst een heel getal is tussen de grenzen van het veld.
 * @param {string} value Tekst.
 * @param {number} min Laagste waarde.
 * @param {number} max Hoogste waarde.
 * @returns {boolean} Waar als het klopt.
 */
function isIntegerBetween(value, min, max) {
  return /^-?\d{1,15}$/.test(value) && Number(value) >= min && Number(value) <= max;
}

/**
 * De vormcontroles van een veld met hun standaardmelding, in volgorde. Alleen voor een ingevulde waarde.
 * @param {FormField} field Veld.
 * @returns {Array<{check: (value: string) => boolean, message: string}>} Controles.
 */
function formatChecks(field) {
  const { options, check } = field;
  const checks = [];
  if (options) checks.push({ check: (/** @type {string} */ value) => options.some((option) => option.value === value), message: MESSAGES.option });
  if (field.type === 'email') checks.push({ check: (/** @type {string} */ value) => EMAIL_PATTERN.test(value), message: MESSAGES.email });
  if (field.type === 'tel') checks.push({ check: (/** @type {string} */ value) => PHONE_PATTERN.test(value), message: MESSAGES.phone });
  if (field.type === 'date') checks.push({ check: isValidDate, message: MESSAGES.date });
  if (field.type === 'integer') {
    const min = field.min ?? Number.MIN_SAFE_INTEGER;
    const max = field.max ?? Number.MAX_SAFE_INTEGER;
    checks.push({ check: (/** @type {string} */ value) => isIntegerBetween(value, min, max), message: `Vul een heel getal in van ${min} tot en met ${max}.` });
  }
  if (check) checks.push({ check, message: MESSAGES.invalid });
  return checks;
}

/**
 * Het Zod-schema van één veld, voor een al schoongemaakte tekst. Volgorde van de controles (de eerste melding telt):
 * verplicht, lengte, keuze uit de opties, e-mailadres, telefoonnummer, datum, heel getal, eigen controle. Een leeg
 * niet-verplicht veld is goed. Meldingen uit `field.messages` gaan voor de vaste meldingen.
 * @param {FormField} field Veld.
 * @param {{consentMessage?: string}} [messages] Eigen melding bij een verplicht vinkje dat niet is aangevinkt.
 * @returns {z.ZodString} Schema.
 */
function fieldSchema(field, messages = {}) {
  const own = field.messages || {};
  const { max } = field;
  let schema = z.string();
  if (field.required) {
    const fallback = field.type === 'checkbox' ? (messages.consentMessage || MESSAGES.consent) : MESSAGES.required;
    schema = schema.refine((value) => value !== '', { error: own.required || fallback });
  }
  if (max && field.type !== 'integer') schema = schema.refine((value) => value.length <= max, { error: own.max || `Maximaal ${max} tekens.` });
  for (const { check, message } of formatChecks(field)) {
    schema = schema.refine((value) => !value || check(value), { error: own.invalid || message });
  }
  return schema;
}

/**
 * Het schema van een formulier: per veld `fieldSchema`, op naam.
 * @template {FormField} Field
 * @param {ReadonlyArray<Field>} fields Velden.
 * @param {{consentMessage?: string}} [messages] Eigen melding bij een verplicht vinkje.
 * @returns {z.ZodObject<{[Name in Field['name']]: z.ZodString}>} Schema; `z.infer` geeft een tekst per veldnaam.
 */
function schemaFromFields(fields, messages = {}) {
  const shape = Object.fromEntries(fields.map((field) => [field.name, fieldSchema(field, messages)]));
  return /** @type {z.ZodObject<{[Name in Field['name']]: z.ZodString}>} */ (z.object(shape));
}

/**
 * De schone waarden van alle velden, op naam.
 * @param {ReadonlyArray<{name: string, type?: string, checkedValue?: string}>} fields Velden.
 * @param {Record<string, unknown>|undefined} body Ingezonden velden.
 * @returns {Record<string, string>} Waarden.
 */
function cleanValues(fields, body) {
  const input = body || {};
  return Object.fromEntries(fields.map((field) => [field.name, cleanFieldInput(field, Object.hasOwn(input, field.name) ? input[field.name] : undefined)]));
}

/**
 * De eerste melding per veld uit de uitkomst van Zod; een melding zonder veld komt onder `_form`.
 * @param {{success: boolean, error?: {issues: ReadonlyArray<{path: ReadonlyArray<PropertyKey>, message: string}>}}} result Uitkomst.
 * @returns {Record<string, string>} Meldingen.
 */
function firstErrors(result) {
  /** @type {Record<string, string>} */
  const errors = {};
  for (const issue of result.success ? [] : result.error?.issues || []) {
    const name = String(issue.path[0] ?? '_form');
    if (!Object.hasOwn(errors, name)) errors[name] = issue.message;
  }
  return errors;
}

/**
 * Maakt de invoer schoon en controleert hem met het schema.
 * @template {z.ZodType<Record<string, string>>} Schema
 * @param {Schema} schema Schema van het formulier (`schemaFromFields`, eventueel met `superRefine` voor regels over
 *   meer velden).
 * @param {ReadonlyArray<{name: string, type?: string, checkedValue?: string}>} fields Velden (voor het schoonmaken).
 * @param {Record<string, unknown>|undefined} body Ingezonden velden.
 * @returns {{values: z.infer<Schema>, errors: Record<string, string>}} Schone waarden en de eerste melding per veld.
 */
function parseForm(schema, fields, body) {
  const values = /** @type {z.infer<Schema>} */ (cleanValues(fields, body));
  return { values, errors: firstErrors(schema.safeParse(values)) };
}

/**
 * Als `parseForm`, voor een schema met een controle die moet wachten (zoals de wachtwoordcontrole, die een lekkenlijst
 * kan raadplegen).
 * @template {z.ZodType<Record<string, string>>} Schema
 * @param {Schema} schema Schema van het formulier.
 * @param {ReadonlyArray<{name: string, type?: string, checkedValue?: string}>} fields Velden (voor het schoonmaken).
 * @param {Record<string, unknown>|undefined} body Ingezonden velden.
 * @returns {Promise<{values: z.infer<Schema>, errors: Record<string, string>}>} Schone waarden en meldingen.
 */
async function parseFormAsync(schema, fields, body) {
  const values = /** @type {z.infer<Schema>} */ (cleanValues(fields, body));
  return { values, errors: firstErrors(await schema.safeParseAsync(values)) };
}

/**
 * De eerste melding in de volgorde van de velden, voor een scherm dat één melding boven het formulier toont.
 * @param {Record<string, string>} errors Meldingen per veld (uit `parseForm`).
 * @param {ReadonlyArray<{name: string}>} fields Velden, in de volgorde van het formulier.
 * @returns {string} De eerste melding, een melding zonder veld als die er alleen is, of leeg.
 */
function firstMessage(errors, fields) {
  const field = fields.find((item) => Object.hasOwn(errors, item.name));
  return field ? errors[field.name] : errors._form || '';
}

/**
 * Een lijst id's uit een formulierveld dat één of meer keer voorkomt (selectievakjes, meervoudige keuze): alleen
 * gehele getallen van hoogstens negen cijfers, zonder dubbele.
 * @param {unknown} value Invoer.
 * @returns {number[]} Id's.
 */
function idList(value) {
  const items = Array.isArray(value) ? value : [value];
  return [...new Set(items.filter((item) => typeof item === 'string' && /^\d{1,9}$/.test(item)).map(Number))];
}

module.exports = { fieldSchema, schemaFromFields, parseForm, parseFormAsync, firstMessage, cleanFieldInput, isValidDate, idList, EMAIL_PATTERN, PHONE_PATTERN, MESSAGES };
