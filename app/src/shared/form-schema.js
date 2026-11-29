// @ts-check
/**
 * Invoercontrole met Zod voor formulieren die uit een lijst velden bestaan (contactformulier, aanmeldformulier, de
 * persoonsgegevens in het CRM). Eén bron: de velddefinitie (`name`, `type`, `required`, `max`, `options`) bepaalt
 * zowel het formulier als het schema, en het type van de waarden volgt met `z.infer` uit het schema.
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
};

/**
 * Eén veld van een formulier, zoals de modules het beschrijven.
 * @typedef {{name: string, type?: string, required?: boolean, max?: number, options?: ReadonlyArray<{value: string}>}} FormField
 */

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
 * een tekstvak). Een selectievakje telt alleen als akkoord met precies de waarde die het formulier verstuurt (bewijs
 * voor het tijdstip van de toestemming).
 * @param {{type?: string}} field Veld.
 * @param {unknown} raw Ingezonden waarde.
 * @returns {string} Schone waarde, of een lege tekst.
 */
function cleanFieldInput(field, raw) {
  let value = typeof raw === 'string' ? raw.replace(FORM_CONTROL_CHARACTERS, '').replace(/\r\n/g, '\n').trim() : '';
  if (field.type !== 'textarea') value = value.replace(/\s+/g, ' ');
  if (field.type === 'checkbox' && value !== 'ja') value = '';
  return value;
}

/**
 * Het Zod-schema van één veld, voor een al schoongemaakte tekst. Volgorde van de controles (de eerste melding telt):
 * verplicht, lengte, keuze uit de opties, e-mailadres, telefoonnummer, datum. Een leeg niet-verplicht veld is goed.
 * @param {FormField} field Veld.
 * @param {{consentMessage?: string}} [messages] Eigen melding bij een verplicht vinkje dat niet is aangevinkt.
 * @returns {z.ZodString} Schema.
 */
function fieldSchema(field, messages = {}) {
  /**
   * Een controle die alleen geldt als het veld is ingevuld.
   * @param {(value: string) => boolean} check Controle.
   * @returns {(value: string) => boolean} Controle die lege waarden doorlaat.
   */
  const whenFilled = (check) => (value) => !value || check(value);
  const { max, options } = field;
  let schema = z.string();
  if (field.required) {
    schema = schema.refine((value) => value !== '', { error: field.type === 'checkbox' ? (messages.consentMessage || MESSAGES.consent) : MESSAGES.required });
  }
  if (max) schema = schema.refine((value) => value.length <= max, { error: `Maximaal ${max} tekens.` });
  if (options) schema = schema.refine(whenFilled((value) => options.some((option) => option.value === value)), { error: MESSAGES.option });
  if (field.type === 'email') schema = schema.refine(whenFilled((value) => EMAIL_PATTERN.test(value)), { error: MESSAGES.email });
  if (field.type === 'tel') schema = schema.refine(whenFilled((value) => PHONE_PATTERN.test(value)), { error: MESSAGES.phone });
  if (field.type === 'date') schema = schema.refine(whenFilled(isValidDate), { error: MESSAGES.date });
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
 * Maakt de invoer schoon en controleert hem met het schema.
 * @template {z.ZodType<Record<string, string>>} Schema
 * @param {Schema} schema Schema van het formulier (`schemaFromFields`, eventueel met `superRefine` voor regels over
 *   meer velden).
 * @param {ReadonlyArray<{name: string, type?: string}>} fields Velden (voor het schoonmaken).
 * @param {Record<string, unknown>} body Ingezonden velden.
 * @returns {{values: z.infer<Schema>, errors: Record<string, string>}} Schone waarden en de eerste melding per veld.
 */
function parseForm(schema, fields, body) {
  const values = /** @type {z.infer<Schema>} */ (Object.fromEntries(fields.map((field) => [field.name, cleanFieldInput(field, body[field.name])])));
  /** @type {Record<string, string>} */
  const errors = {};
  const result = schema.safeParse(values);
  if (!result.success) {
    for (const issue of result.error.issues) {
      const name = String(issue.path[0] ?? '_form');
      if (!errors[name]) errors[name] = issue.message;
    }
  }
  return { values, errors };
}

module.exports = { fieldSchema, schemaFromFields, parseForm, cleanFieldInput, isValidDate, EMAIL_PATTERN, PHONE_PATTERN };
