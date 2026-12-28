// @ts-check
/**
 * De formulieren van de publieke site (contact en aanmelden) naar de Laravel-API (`POST /api/public/contact` en
 * `/api/public/aanmelden`, 2.B4/2.B5). De site controleert de velden zelf nog (zodat de bezoeker dezelfde meldingen en
 * ingevulde waarden terugziet) en stuurt ze daarna door; de API controleert alles opnieuw, controleert de captcha, slaat op
 * en mailt kantoor en de reiziger. Dit bestand zet de velden om (ja/nee en vinkjes worden echte waarden) en het antwoord
 * van de API in een vorm die de routes tonen.
 */
const { PublicApiError } = require('./public-api-client');

/** Ja/nee-vragen van het aanmeldformulier: de API wil een echte waar/onwaar. */
const YES_NO_FIELDS = ['earlier_trip', 'credit_card', 'driver_interest', 'driver_before'];

/** Vinkjes van het aanmeldformulier; elk is hier waar als het vinkje stond. */
const CHECKBOX_FIELDS = ['consent_religion', 'consent_health', 'consent_guardian'];

/** Tekstvelden die de API (en de database) als tekst verwacht en die leeg mogen zijn. */
const TEXT_FIELDS = [
  'gender', 'first_names', 'call_name', 'last_name', 'email', 'email_confirm', 'mobile', 'phone', 'street', 'postal_code', 'city',
  'occupation', 'birth_date', 'nationality', 'document_type', 'document_number', 'document_valid_until', 'emergency_phone',
  'church', 'particulars', 'guardian_name', 'guardian_relation', 'guardian_email', 'guardian_phone', 'travel_with',
  'driver_when', 'payment_choice',
];

/** Melding als de API niet bereikbaar is. */
const UNREACHABLE = 'Je bericht kon nu niet worden verstuurd. Probeer het over een paar minuten opnieuw.';

/** Code waarmee de API zegt dat de captcha niet te controleren is; die melding is wel voor de bezoeker bedoeld. */
const CAPTCHA_UNAVAILABLE = 'captcha_unavailable';

/**
 * Het antwoord van de API als uitkomst voor de route.
 * `formErrors` is wat het formulier toont: de fouten per veld, of zonder die één melding bovenaan (`_form`).
 * @typedef {{ok: boolean, status: number, message: string, errors: Record<string, string>, formErrors: Record<string, string>}} FormOutcome
 */

/**
 * Zet het antwoord van de API om: bij gelukt niets meer, anders de melding en de fouten per veld (eerste melding per veld).
 * @param {{status: number, json: any}} answer Status en inhoud.
 * @returns {FormOutcome} Uitkomst.
 */
function outcomeOf(answer) {
  if (answer.status >= 200 && answer.status < 300) return { ok: true, status: answer.status, message: '', errors: {}, formErrors: {} };
  const json = answer.json && typeof answer.json === 'object' ? answer.json : {};
  /** @type {Record<string, string>} */
  const errors = {};
  if (json.errors && typeof json.errors === 'object') {
    for (const [field, messages] of Object.entries(json.errors)) {
      const first = Array.isArray(messages) ? messages[0] : messages;
      if (typeof first === 'string') errors[field] = first;
    }
  }
  // Bij een storing (5xx) is de melding van de API technisch en Engels ("Server Error"): dan de eigen tekst.
  const meantForVisitor = answer.status < 500 || json.code === CAPTCHA_UNAVAILABLE;
  const message = meantForVisitor && typeof json.message === 'string' && json.message ? json.message : UNREACHABLE;
  return { ok: false, status: answer.status, message, errors, formErrors: Object.keys(errors).length ? errors : { _form: message } };
}

/**
 * Maakt de functies die de formulieren versturen.
 * @param {{submit: (path: string, body: any) => Promise<{status: number, json: any}>}} client Client van de API.
 * @returns {{contact: (values: Record<string, any>, trip: (any|null), captchaToken?: string) => Promise<FormOutcome>, booking: (values: Record<string, any>, trip: any, captchaToken?: string) => Promise<FormOutcome>}} De functies.
 */
function createApiForms(client) {
  /**
   * Verstuurt naar de API; een API die niet bereikbaar is, wordt een melding voor de bezoeker (503).
   * @param {string} path Pad onder `/api/public`.
   * @param {any} body Velden.
   * @returns {Promise<FormOutcome>} Uitkomst.
   */
  const send = async (path, body) => {
    try {
      return outcomeOf(await client.submit(path, body));
    } catch (error) {
      if (!(error instanceof PublicApiError)) throw error;
      return { ok: false, status: 503, message: UNREACHABLE, errors: {}, formErrors: { _form: UNREACHABLE } };
    }
  };

  return {
    /**
     * Het contactformulier.
     * @param {Record<string, any>} values Gecontroleerde waarden (naam, e-mail, telefoon, onderwerp, bericht).
     * @param {(any|null)} trip De reis waar de bezoeker vandaan komt (uit de API), of null.
     * @param {string} [captchaToken] Token van de captcha.
     * @returns {Promise<FormOutcome>} Uitkomst.
     */
    contact: (values, trip, captchaToken) => send('/contact', {
      name: values.name,
      phone: values.phone,
      email: values.email,
      subject: values.subject,
      message: values.message,
      consent: true,
      trip_id: trip && typeof trip.id === 'string' ? trip.id : null,
      captcha_token: captchaToken || null,
    }),

    /**
     * Het aanmeldformulier.
     * @param {Record<string, any>} values Gecontroleerde waarden van het formulier.
     * @param {any} trip De reis (uit de API, met `id`).
     * @param {string} [captchaToken] Token van de captcha.
     * @returns {Promise<FormOutcome>} Uitkomst.
     */
    booking: (values, trip, captchaToken) => {
      /** @type {Record<string, any>} */
      const body = { trip_id: trip.id, consent: true, captcha_token: captchaToken || null };
      for (const name of TEXT_FIELDS) body[name] = values[name] === undefined ? null : values[name];
      for (const name of YES_NO_FIELDS) body[name] = values[name] === 'ja';
      for (const name of CHECKBOX_FIELDS) body[name] = values[name] === 'ja';
      return send('/aanmelden', body);
    },
  };
}

module.exports = { createApiForms, outcomeOf, UNREACHABLE };
